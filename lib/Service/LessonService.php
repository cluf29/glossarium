<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Service;

use DateTime;
use DateTimeZone;
use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\LessonMapper;
use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\ProgressMapper;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Db\WordMapper;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\PermissionDeniedException;
use OCA\Glossarium\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Lessons and words content management with owner/shared access checks.
 *
 * Every lesson is either owned by the caller, shared read-only through an
 * owner-level share, or invisible (404). A shared lesson rejects any write
 * with 403 (PermissionDeniedException).
 */
class LessonService {
	public const ROLE_OWNER = 'owner';
	public const ROLE_SHARED = 'shared';

	public const MAX_TITLE = 255;
	public const MAX_DESCRIPTION = 10000;
	public const MAX_WORD_TEXT = 255;
	public const MAX_EXAMPLE = 512;
	private const LANG_PATTERN = '/^[a-z]{2}$/';

	public function __construct(
		private readonly LessonMapper $lessonMapper,
		private readonly WordMapper $wordMapper,
		private readonly ShareMapper $shareMapper,
		private readonly LessonImportParser $importParser,
		private readonly ProgressMapper $progressMapper,
	) {
	}

	/**
	 * Lessons accessible to the caller: owned first, then shared notebooks
	 * grouped by owner, each ordered by sort_order then id.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function listLessons(string $userId): array {
		$owned = $this->lessonMapper->findByOwner($userId);

		$sharedOwnerIds = [];
		foreach ($this->shareMapper->findBySharedUser($userId) as $share) {
			$ownerId = (string)$share->getOwnerUserId();
			if ($ownerId !== $userId) {
				$sharedOwnerIds[$ownerId] = true;
			}
		}
		$shared = $this->lessonMapper->findByOwners(array_keys($sharedOwnerIds));

		$entries = [];
		foreach ($owned as $lesson) {
			$entries[] = [$lesson, self::ROLE_OWNER];
		}
		foreach ($shared as $lesson) {
			$entries[] = [$lesson, self::ROLE_SHARED];
		}

		$lessonIds = array_map(static fn (array $entry): int => (int)$entry[0]->getId(), $entries);
		$counts = $this->wordMapper->countByLessonIds($lessonIds);

		$result = [];
		foreach ($entries as [$lesson, $role]) {
			$lessonId = (int)$lesson->getId();
			$result[] = $this->lessonSummary($lesson, $role, $counts[$lessonId] ?? 0);
		}
		return $result;
	}

	/**
	 * Lesson detail with its words, ordered by introduction order.
	 *
	 * @return array<string, mixed>
	 * @throws NotFoundException when the lesson does not exist or is not accessible
	 */
	public function getLesson(string $userId, int $lessonId): array {
		[$lesson, $role] = $this->resolveLessonAccess($userId, $lessonId);
		$words = $this->wordMapper->findByLesson($lessonId);
		return $this->lessonDetail($lesson, $role, $words, $this->progressByWord($userId, $words));
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws ValidationException
	 */
	public function createLesson(string $userId, array $data): array {
		$title = $this->parseRequiredText($data['title'] ?? null, 'Le titre', self::MAX_TITLE);
		$description = array_key_exists('description', $data)
			? $this->parseOptionalText($data['description'], 'La description', self::MAX_DESCRIPTION)
			: null;
		$sourceLang = $this->parseLangWithDefault($data, 'sourceLang', 'en', 'La langue source');
		$targetLang = $this->parseLangWithDefault($data, 'targetLang', 'fr', 'La langue cible');
		$sortOrder = array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null
			? $this->parseSortOrder($data['sortOrder'])
			: 0;

		$now = $this->now();
		$lesson = new Lesson();
		$lesson->setOwnerUserId($userId);
		$lesson->setTitle($title);
		$lesson->setDescription($description);
		$lesson->setSourceLang($sourceLang);
		$lesson->setTargetLang($targetLang);
		$lesson->setSortOrder($sortOrder);
		$lesson->setCreatedAt($now);
		$lesson->setUpdatedAt($now);
		$lesson = $this->lessonMapper->insert($lesson);

		return $this->lessonDetail($lesson, self::ROLE_OWNER, []);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws NotFoundException
	 * @throws PermissionDeniedException
	 * @throws ValidationException
	 */
	public function updateLesson(string $userId, int $lessonId, array $data): array {
		[$lesson, $role] = $this->resolveLessonAccess($userId, $lessonId);
		$this->requireOwner($role);

		$changed = false;
		if (array_key_exists('title', $data)) {
			$lesson->setTitle($this->parseRequiredText($data['title'], 'Le titre', self::MAX_TITLE));
			$changed = true;
		}
		if (array_key_exists('description', $data)) {
			$lesson->setDescription(
				$this->parseOptionalText($data['description'], 'La description', self::MAX_DESCRIPTION)
			);
			$changed = true;
		}
		if (array_key_exists('sourceLang', $data)) {
			$lesson->setSourceLang($this->parseLang($data['sourceLang'], 'La langue source'));
			$changed = true;
		}
		if (array_key_exists('targetLang', $data)) {
			$lesson->setTargetLang($this->parseLang($data['targetLang'], 'La langue cible'));
			$changed = true;
		}
		if (array_key_exists('sortOrder', $data)) {
			$lesson->setSortOrder($this->parseSortOrder($data['sortOrder']));
			$changed = true;
		}

		if ($changed) {
			$lesson->setUpdatedAt($this->now());
			$lesson = $this->lessonMapper->update($lesson);
		}

		$words = $this->wordMapper->findByLesson($lessonId);
		return $this->lessonDetail($lesson, $role, $words, $this->progressByWord($userId, $words));
	}

	/**
	 * Deletes the lesson, its words and the progress rows attached to them.
	 *
	 * @throws NotFoundException
	 * @throws PermissionDeniedException
	 */
	public function deleteLesson(string $userId, int $lessonId): void {
		[$lesson, $role] = $this->resolveLessonAccess($userId, $lessonId);
		$this->requireOwner($role);

		$wordIds = $this->wordMapper->findIdsByLesson($lessonId);
		$this->wordMapper->deleteProgressByWordIds($wordIds);
		$this->wordMapper->deleteByLesson($lessonId);
		$this->lessonMapper->delete($lesson);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws NotFoundException
	 * @throws PermissionDeniedException
	 * @throws ValidationException
	 */
	public function addWord(string $userId, int $lessonId, array $data): array {
		[$lesson, $role] = $this->resolveLessonAccess($userId, $lessonId);
		$this->requireOwner($role);

		$sourceText = $this->parseRequiredText($data['sourceText'] ?? null, 'Le texte source', self::MAX_WORD_TEXT);
		$targetText = $this->parseRequiredText($data['targetText'] ?? null, 'Le texte cible', self::MAX_WORD_TEXT);
		$exampleSource = array_key_exists('exampleSource', $data)
			? $this->parseOptionalText($data['exampleSource'], 'L\'exemple source', self::MAX_EXAMPLE)
			: null;
		$exampleTarget = array_key_exists('exampleTarget', $data)
			? $this->parseOptionalText($data['exampleTarget'], 'L\'exemple cible', self::MAX_EXAMPLE)
			: null;
		$sortOrder = array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null
			? $this->parseSortOrder($data['sortOrder'])
			: $this->wordMapper->nextSortOrder($lessonId);

		$word = new Word();
		$word->setLessonId($lessonId);
		$word->setSourceText($sourceText);
		$word->setTargetText($targetText);
		$word->setExampleSource($exampleSource);
		$word->setExampleTarget($exampleTarget);
		$word->setSortOrder($sortOrder);
		$word->setCreatedAt($this->now());
		$word = $this->wordMapper->insert($word);

		$this->touchLesson($lesson);

		return $word->jsonSerialize();
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws NotFoundException
	 * @throws PermissionDeniedException
	 * @throws ValidationException
	 */
	public function updateWord(string $userId, int $wordId, array $data): array {
		$word = $this->findWordOrFail($wordId);
		[$lesson, $role] = $this->resolveLessonAccess($userId, (int)$word->getLessonId());
		$this->requireOwner($role);

		$changed = false;
		if (array_key_exists('sourceText', $data)) {
			$word->setSourceText($this->parseRequiredText($data['sourceText'], 'Le texte source', self::MAX_WORD_TEXT));
			$changed = true;
		}
		if (array_key_exists('targetText', $data)) {
			$word->setTargetText($this->parseRequiredText($data['targetText'], 'Le texte cible', self::MAX_WORD_TEXT));
			$changed = true;
		}
		if (array_key_exists('exampleSource', $data)) {
			$word->setExampleSource(
				$this->parseOptionalText($data['exampleSource'], 'L\'exemple source', self::MAX_EXAMPLE)
			);
			$changed = true;
		}
		if (array_key_exists('exampleTarget', $data)) {
			$word->setExampleTarget(
				$this->parseOptionalText($data['exampleTarget'], 'L\'exemple cible', self::MAX_EXAMPLE)
			);
			$changed = true;
		}
		if (array_key_exists('sortOrder', $data)) {
			$word->setSortOrder($this->parseSortOrder($data['sortOrder']));
			$changed = true;
		}

		if ($changed) {
			$word = $this->wordMapper->update($word);
			$this->touchLesson($lesson);
		}

		return $word->jsonSerialize();
	}

	/**
	 * Deletes a word and its progress rows.
	 *
	 * @throws NotFoundException
	 * @throws PermissionDeniedException
	 */
	public function deleteWord(string $userId, int $wordId): void {
		$word = $this->findWordOrFail($wordId);
		[$lesson, $role] = $this->resolveLessonAccess($userId, (int)$word->getLessonId());
		$this->requireOwner($role);

		$this->wordMapper->deleteProgressByWordIds([$wordId]);
		$this->wordMapper->delete($word);
		$this->touchLesson($lesson);
	}

	/**
	 * Imports words pasted as TSV, `EN = FR` or Markdown table rows.
	 *
	 * @return array{imported: int, skipped: list<array{line: int, reason: string}>}
	 * @throws NotFoundException
	 * @throws PermissionDeniedException
	 * @throws ValidationException
	 */
	public function importWords(string $userId, int $lessonId, string $text): array {
		[$lesson, $role] = $this->resolveLessonAccess($userId, $lessonId);
		$this->requireOwner($role);

		$parsed = $this->importParser->parse($text);
		$nextSortOrder = $this->wordMapper->nextSortOrder($lessonId);
		$now = $this->now();
		$imported = 0;

		foreach ($parsed['words'] as $row) {
			$word = new Word();
			$word->setLessonId($lessonId);
			$word->setSourceText($row['sourceText']);
			$word->setTargetText($row['targetText']);
			$word->setExampleSource(null);
			$word->setExampleTarget(null);
			$word->setSortOrder($nextSortOrder++);
			$word->setCreatedAt($now);
			$this->wordMapper->insert($word);
			$imported++;
		}

		if ($imported > 0) {
			$this->touchLesson($lesson);
		}

		return [
			'imported' => $imported,
			'skipped' => $parsed['skipped'],
		];
	}

	/**
	 * @return array{0: Lesson, 1: string} lesson and role (owner|shared)
	 * @throws NotFoundException when the lesson does not exist or is not accessible
	 */
	private function resolveLessonAccess(string $userId, int $lessonId): array {
		try {
			$lesson = $this->lessonMapper->find($lessonId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Leçon introuvable', 0, $e);
		}
		if ($lesson->getOwnerUserId() === $userId) {
			return [$lesson, self::ROLE_OWNER];
		}
		$ownerId = (string)$lesson->getOwnerUserId();
		if ($this->shareMapper->findOneByPair($ownerId, $userId) !== null) {
			return [$lesson, self::ROLE_SHARED];
		}
		throw new NotFoundException('Leçon introuvable');
	}

	/**
	 * @throws PermissionDeniedException
	 */
	private function requireOwner(string $role): void {
		if ($role !== self::ROLE_OWNER) {
			throw new PermissionDeniedException('Leçon en lecture seule');
		}
	}

	/**
	 * @throws NotFoundException
	 */
	private function findWordOrFail(int $wordId): Word {
		try {
			return $this->wordMapper->find($wordId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Mot introuvable', 0, $e);
		}
	}

	private function touchLesson(Lesson $lesson): void {
		$lesson->setUpdatedAt($this->now());
		$this->lessonMapper->update($lesson);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function lessonSummary(Lesson $lesson, string $role, int $wordCount): array {
		return array_merge($this->serializeLesson($lesson, $role), [
			'role' => $role,
			'wordCount' => $wordCount,
		]);
	}

	/**
	 * Shared lessons do not expose the owner's Nextcloud user id; owned
	 * lessons keep it for the owner's own data.
	 *
	 * @return array<string, mixed>
	 */
	private function serializeLesson(Lesson $lesson, string $role): array {
		$data = $lesson->jsonSerialize();
		if ($role === self::ROLE_SHARED) {
			unset($data['ownerUserId']);
		}
		return $data;
	}

	/**
	 * @param Word[] $words
	 * @return array<int, Progress> word id => progress
	 */
	private function progressByWord(string $userId, array $words): array {
		if ($words === []) {
			return [];
		}
		$wordIds = array_map(static fn (Word $word): int => (int)$word->getId(), $words);
		$map = [];
		foreach ($this->progressMapper->findByUserAndWords($userId, $wordIds) as $progress) {
			$map[(int)$progress->getWordId()] = $progress;
		}
		return $map;
	}

	/**
	 * @param Word[] $words
	 * @param array<int, Progress> $progressByWord
	 * @return array<string, mixed>
	 */
	private function lessonDetail(Lesson $lesson, string $role, array $words, array $progressByWord = []): array {
		$serializedWords = [];
		foreach ($words as $word) {
			$progress = $progressByWord[(int)$word->getId()] ?? null;
			$serializedWords[] = array_merge($word->jsonSerialize(), [
				'box' => $progress?->getBox() ?? 0,
				'dueDate' => $progress?->getDueDate(),
				'lastReviewedAt' => $progress?->getLastReviewedAt()?->format(DateTime::ATOM),
				'correctCount' => $progress?->getCorrectCount() ?? 0,
				'wrongCount' => $progress?->getWrongCount() ?? 0,
				'seen' => $progress !== null,
			]);
		}
		return array_merge($this->serializeLesson($lesson, $role), [
			'role' => $role,
			'wordCount' => count($words),
			'words' => $serializedWords,
		]);
	}

	private function parseRequiredText(mixed $value, string $label, int $max): string {
		if (!is_string($value)) {
			throw new ValidationException(sprintf('%s est requis', $label));
		}
		$trimmed = trim($value);
		if ($trimmed === '') {
			throw new ValidationException(sprintf('%s est requis', $label));
		}
		if (mb_strlen($trimmed) > $max) {
			throw new ValidationException(sprintf('%s ne doit pas dépasser %d caractères', $label, $max));
		}
		return $trimmed;
	}

	private function parseOptionalText(mixed $value, string $label, int $max): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value)) {
			throw new ValidationException(sprintf('%s doit être un texte', $label));
		}
		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}
		if (mb_strlen($trimmed) > $max) {
			throw new ValidationException(sprintf('%s ne doit pas dépasser %d caractères', $label, $max));
		}
		return $trimmed;
	}

	private function parseLang(mixed $value, string $label): string {
		if (!is_string($value)) {
			throw new ValidationException(sprintf('%s est requise', $label));
		}
		$lang = trim($value);
		if (preg_match(self::LANG_PATTERN, $lang) !== 1) {
			throw new ValidationException(sprintf(
				'%s doit être un code de langue de 2 lettres minuscules (ex. en)',
				$label
			));
		}
		return $lang;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function parseLangWithDefault(array $data, string $key, string $default, string $label): string {
		if (!array_key_exists($key, $data) || $data[$key] === null) {
			return $default;
		}
		return $this->parseLang($data[$key], $label);
	}

	private function parseSortOrder(mixed $value): int {
		if (is_int($value)) {
			return $value;
		}
		if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
			return (int)trim($value);
		}
		throw new ValidationException('L\'ordre doit être un entier');
	}

	private function now(): DateTime {
		return new DateTime('now', new DateTimeZone('UTC'));
	}
}
