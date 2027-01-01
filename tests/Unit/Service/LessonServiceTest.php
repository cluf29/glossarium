<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Glossarium\Tests\Unit\Service;

use DateTime;
use OCA\Glossarium\Db\Lesson;
use OCA\Glossarium\Db\LessonMapper;
use OCA\Glossarium\Db\Progress;
use OCA\Glossarium\Db\ProgressMapper;
use OCA\Glossarium\Db\Share;
use OCA\Glossarium\Db\ShareMapper;
use OCA\Glossarium\Db\Word;
use OCA\Glossarium\Db\WordMapper;
use OCA\Glossarium\Exception\NotFoundException;
use OCA\Glossarium\Exception\PermissionDeniedException;
use OCA\Glossarium\Exception\ValidationException;
use OCA\Glossarium\Service\LessonImportParser;
use OCA\Glossarium\Service\LessonService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class LessonServiceTest extends TestCase {
	private LessonMapper&MockObject $lessonMapper;
	private WordMapper&MockObject $wordMapper;
	private ShareMapper&MockObject $shareMapper;
	private LessonImportParser&MockObject $importParser;
	private ProgressMapper&MockObject $progressMapper;
	private LessonService $service;

	protected function setUp(): void {
		$this->lessonMapper = $this->createMock(LessonMapper::class);
		$this->wordMapper = $this->createMock(WordMapper::class);
		$this->shareMapper = $this->createMock(ShareMapper::class);
		$this->importParser = $this->createMock(LessonImportParser::class);
		$this->progressMapper = $this->createMock(ProgressMapper::class);
		$this->service = new LessonService(
			$this->lessonMapper,
			$this->wordMapper,
			$this->shareMapper,
			$this->importParser,
			$this->progressMapper,
		);
	}

	private function lesson(int $id, string $owner = 'papa', string $title = 'Unit 1'): Lesson {
		$lesson = new Lesson();
		$lesson->setId($id);
		$lesson->setOwnerUserId($owner);
		$lesson->setTitle($title);
		$lesson->setDescription(null);
		$lesson->setSourceLang('en');
		$lesson->setTargetLang('fr');
		$lesson->setSortOrder(0);
		$lesson->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		$lesson->setUpdatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $lesson;
	}

	private function word(int $id, int $lessonId, string $source = 'apple', string $target = 'pomme'): Word {
		$word = new Word();
		$word->setId($id);
		$word->setLessonId($lessonId);
		$word->setSourceText($source);
		$word->setTargetText($target);
		$word->setExampleSource(null);
		$word->setExampleTarget(null);
		$word->setSortOrder(0);
		$word->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $word;
	}

	private function share(string $owner, string $shared): Share {
		$share = new Share();
		$share->setId(1);
		$share->setOwnerUserId($owner);
		$share->setSharedUserId($shared);
		$share->setCreatedAt(new DateTime('2027-01-01T10:00:00+00:00'));
		return $share;
	}

	// --- listLessons ---

	public function testListLessonsReturnsOwnedThenSharedWithRolesAndWordCounts(): void {
		$this->lessonMapper->method('findByOwner')->with('papa')->willReturn([
			$this->lesson(1, 'papa', 'Unit 1'),
			$this->lesson(2, 'papa', 'Unit 2'),
		]);
		$this->shareMapper->method('findBySharedUser')->with('papa')->willReturn([
			$this->share('maman', 'papa'),
		]);
		$this->lessonMapper->expects($this->once())->method('findByOwners')
			->with(['maman'])
			->willReturn([$this->lesson(3, 'maman', 'Die Familie')]);
		$this->wordMapper->method('countByLessonIds')
			->with([1, 2, 3])
			->willReturn([1 => 5, 3 => 2]);

		$lessons = $this->service->listLessons('papa');

		$this->assertCount(3, $lessons);
		$this->assertSame([1, 2, 3], array_column($lessons, 'id'));
		$this->assertSame(['owner', 'owner', 'shared'], array_column($lessons, 'role'));
		$this->assertSame([5, 0, 2], array_column($lessons, 'wordCount'));
		$this->assertSame('papa', $lessons[0]['ownerUserId']);
		$this->assertSame('papa', $lessons[1]['ownerUserId']);
		$this->assertArrayNotHasKey('ownerUserId', $lessons[2]);
	}

	public function testListLessonsIgnoresSelfShareRow(): void {
		$this->lessonMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->willReturn([
			$this->share('papa', 'papa'),
		]);
		$this->lessonMapper->expects($this->once())->method('findByOwners')
			->with([])
			->willReturn([]);
		$this->wordMapper->method('countByLessonIds')->with([])->willReturn([]);

		$this->assertSame([], $this->service->listLessons('papa'));
	}

	// --- getLesson ---

	public function testGetLessonReturnsWordsForOwner(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->wordMapper->method('findByLesson')->with(1)->willReturn([
			$this->word(10, 1),
			$this->word(11, 1, 'cat', 'chat'),
		]);
		$this->progressMapper->method('findByUserAndWords')->with('papa', [10, 11])->willReturn([]);

		$lesson = $this->service->getLesson('papa', 1);

		$this->assertSame(1, $lesson['id']);
		$this->assertSame('papa', $lesson['ownerUserId']);
		$this->assertSame('owner', $lesson['role']);
		$this->assertSame(2, $lesson['wordCount']);
		$this->assertSame([10, 11], array_column($lesson['words'], 'id'));
		$this->assertSame(0, $lesson['words'][0]['box']);
		$this->assertFalse($lesson['words'][0]['seen']);
		$this->assertNull($lesson['words'][0]['dueDate']);
		$this->assertSame(0, $lesson['words'][0]['correctCount']);
		$this->assertSame(0, $lesson['words'][0]['wrongCount']);
	}

	public function testGetLessonIncludesCurrentUserProgressPerWord(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->wordMapper->method('findByLesson')->with(1)->willReturn([
			$this->word(10, 1),
			$this->word(11, 1, 'cat', 'chat'),
		]);
		$progress = new Progress();
		$progress->setId(3);
		$progress->setUserId('fils');
		$progress->setWordId(10);
		$progress->setBox(3);
		$progress->setDueDate('2027-01-15');
		$progress->setLastReviewedAt(new DateTime('2027-01-08T10:00:00+00:00'));
		$progress->setCorrectCount(2);
		$progress->setWrongCount(1);
		$progress->setCreatedAt(new DateTime('2027-01-02T10:00:00+00:00'));
		$this->progressMapper->method('findByUserAndWords')->with('fils', [10, 11])->willReturn([$progress]);

		$lesson = $this->service->getLesson('fils', 1);

		$this->assertSame(3, $lesson['words'][0]['box']);
		$this->assertSame('2027-01-15', $lesson['words'][0]['dueDate']);
		$this->assertSame('2027-01-08T10:00:00+00:00', $lesson['words'][0]['lastReviewedAt']);
		$this->assertSame(2, $lesson['words'][0]['correctCount']);
		$this->assertSame(1, $lesson['words'][0]['wrongCount']);
		$this->assertTrue($lesson['words'][0]['seen']);
		$this->assertSame(0, $lesson['words'][1]['box']);
		$this->assertFalse($lesson['words'][1]['seen']);
	}

	public function testGetLessonAllowsSharedUserReadOnly(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->wordMapper->method('findByLesson')->with(1)->willReturn([$this->word(10, 1)]);

		$lesson = $this->service->getLesson('fils', 1);

		$this->assertSame('shared', $lesson['role']);
		$this->assertArrayNotHasKey('ownerUserId', $lesson);
		$this->assertSame(1, $lesson['wordCount']);
	}

	public function testGetLessonMissingThrowsNotFound(): void {
		$this->lessonMapper->method('find')->with(999)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->getLesson('papa', 999);
	}

	public function testGetLessonNotAccessibleThrowsNotFound(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'stranger')->willReturn(null);

		$this->expectException(NotFoundException::class);
		$this->service->getLesson('stranger', 1);
	}

	// --- createLesson ---

	public function testCreateLessonAppliesDefaults(): void {
		$inserted = null;
		$this->lessonMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (Lesson $lesson) use (&$inserted): Lesson {
				$inserted = $lesson;
				$lesson->setId(10);
				return $lesson;
			}
		);

		$result = $this->service->createLesson('papa', ['title' => '  Unit 1  ']);

		$this->assertSame(10, $result['id']);
		$this->assertSame('papa', $result['ownerUserId']);
		$this->assertSame('Unit 1', $result['title']);
		$this->assertNull($result['description']);
		$this->assertSame('en', $result['sourceLang']);
		$this->assertSame('fr', $result['targetLang']);
		$this->assertSame(0, $result['sortOrder']);
		$this->assertSame('owner', $result['role']);
		$this->assertSame(0, $result['wordCount']);
		$this->assertSame([], $result['words']);
		$this->assertInstanceOf(Lesson::class, $inserted);
		$this->assertInstanceOf(DateTime::class, $inserted->getCreatedAt());
		$this->assertInstanceOf(DateTime::class, $inserted->getUpdatedAt());
		$this->assertSame('UTC', $inserted->getCreatedAt()->getTimezone()->getName());
	}

	public function testCreateLessonAppliesProvidedFields(): void {
		$this->lessonMapper->method('insert')->willReturnCallback(
			function (Lesson $lesson): Lesson {
				$lesson->setId(11);
				return $lesson;
			}
		);

		$result = $this->service->createLesson('papa', [
			'title' => 'Die Familie',
			'description' => '  Vocabulaire de base  ',
			'sourceLang' => 'de',
			'targetLang' => 'fr',
			'sortOrder' => '3',
		]);

		$this->assertSame('Die Familie', $result['title']);
		$this->assertSame('Vocabulaire de base', $result['description']);
		$this->assertSame('de', $result['sourceLang']);
		$this->assertSame(3, $result['sortOrder']);
	}

	/**
	 * @return iterable<string, array{0: array<string, mixed>}>
	 */
	public static function invalidLessonPayloads(): iterable {
		yield 'missing title' => [[]];
		yield 'blank title' => [['title' => '   ']];
		yield 'title too long' => [['title' => str_repeat('a', LessonService::MAX_TITLE + 1)]];
		yield 'description too long' => [[
			'title' => 'T',
			'description' => str_repeat('a', LessonService::MAX_DESCRIPTION + 1),
		]];
		yield 'invalid source lang' => [['title' => 'T', 'sourceLang' => 'english']];
		yield 'uppercase target lang' => [['title' => 'T', 'targetLang' => 'FR']];
		yield 'non numeric sort order' => [['title' => 'T', 'sortOrder' => 'first']];
		yield 'boolean sort order' => [['title' => 'T', 'sortOrder' => true]];
	}

	#[DataProvider('invalidLessonPayloads')]
	public function testCreateLessonRejectsInvalidPayload(array $payload): void {
		$this->lessonMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->createLesson('papa', $payload);
	}

	// --- updateLesson ---

	public function testUpdateLessonAsOwnerAppliesFields(): void {
		$lesson = $this->lesson(1);
		$this->lessonMapper->method('find')->with(1)->willReturn($lesson);
		$this->wordMapper->method('findByLesson')->with(1)->willReturn([$this->word(10, 1)]);
		$this->lessonMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Lesson $lesson): Lesson => $lesson);

		$result = $this->service->updateLesson('papa', 1, [
			'title' => 'Unit 1 bis',
			'description' => '   ',
			'sourceLang' => 'de',
			'sortOrder' => 2,
		]);

		$this->assertSame('Unit 1 bis', $result['title']);
		$this->assertNull($result['description']);
		$this->assertSame('de', $result['sourceLang']);
		$this->assertSame('fr', $result['targetLang']);
		$this->assertSame(2, $result['sortOrder']);
		$this->assertSame('owner', $result['role']);
		$this->assertSame(1, $result['wordCount']);
	}

	public function testUpdateLessonAsSharedUserIsForbidden(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->lessonMapper->expects($this->never())->method('update');

		try {
			$this->service->updateLesson('fils', 1, ['title' => 'Hack']);
			$this->fail('Shared user must not update a lesson');
		} catch (PermissionDeniedException $e) {
			$this->assertStringContainsString('lecture seule', $e->getMessage());
		}
	}

	public function testUpdateLessonNotAccessibleThrowsNotFound(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'stranger')->willReturn(null);

		$this->expectException(NotFoundException::class);
		$this->service->updateLesson('stranger', 1, ['title' => 'X']);
	}

	public function testUpdateLessonValidatesFields(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->lessonMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->updateLesson('papa', 1, ['sourceLang' => 'EN']);
	}

	// --- deleteLesson ---

	public function testDeleteLessonOwnerCascadesWordsAndProgress(): void {
		$lesson = $this->lesson(1);
		$this->lessonMapper->method('find')->with(1)->willReturn($lesson);
		$this->wordMapper->method('findIdsByLesson')->with(1)->willReturn([5, 6]);
		$this->wordMapper->expects($this->once())->method('deleteProgressByWordIds')->with([5, 6]);
		$this->wordMapper->expects($this->once())->method('deleteByLesson')->with(1);
		$this->lessonMapper->expects($this->once())->method('delete')
			->with($lesson)
			->willReturn($lesson);

		$this->service->deleteLesson('papa', 1);
	}

	public function testDeleteLessonAsSharedUserIsForbidden(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->wordMapper->expects($this->never())->method('deleteByLesson');
		$this->lessonMapper->expects($this->never())->method('delete');

		$this->expectException(PermissionDeniedException::class);
		$this->service->deleteLesson('fils', 1);
	}

	public function testDeleteLessonMissingThrowsNotFound(): void {
		$this->lessonMapper->method('find')->with(1)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->deleteLesson('papa', 1);
	}

	// --- addWord ---

	public function testAddWordAppendsAfterExistingWords(): void {
		$lesson = $this->lesson(1);
		$this->lessonMapper->method('find')->with(1)->willReturn($lesson);
		$this->wordMapper->method('nextSortOrder')->with(1)->willReturn(3);
		$inserted = null;
		$this->wordMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (Word $word) use (&$inserted): Word {
				$inserted = $word;
				$word->setId(20);
				return $word;
			}
		);
		$this->lessonMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Lesson $lesson): Lesson => $lesson);

		$result = $this->service->addWord('papa', 1, [
			'sourceText' => '  apple  ',
			'targetText' => 'pomme',
			'exampleSource' => 'An apple',
			'exampleTarget' => null,
		]);

		$this->assertSame(20, $result['id']);
		$this->assertSame(1, $result['lessonId']);
		$this->assertSame('apple', $result['sourceText']);
		$this->assertSame('pomme', $result['targetText']);
		$this->assertSame('An apple', $result['exampleSource']);
		$this->assertNull($result['exampleTarget']);
		$this->assertSame(3, $result['sortOrder']);
		$this->assertInstanceOf(Word::class, $inserted);
		$this->assertSame(3, $inserted->getSortOrder());
		$this->assertInstanceOf(DateTime::class, $inserted->getCreatedAt());
	}

	public function testAddWordUsesExplicitSortOrder(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->wordMapper->expects($this->never())->method('nextSortOrder');
		$this->wordMapper->method('insert')->willReturnCallback(
			static function (Word $word): Word {
				$word->setId(21);
				return $word;
			}
		);
		$this->lessonMapper->method('update')->willReturnCallback(static fn (Lesson $l): Lesson => $l);

		$result = $this->service->addWord('papa', 1, [
			'sourceText' => 'apple',
			'targetText' => 'pomme',
			'sortOrder' => '7',
		]);

		$this->assertSame(7, $result['sortOrder']);
	}

	public function testAddWordAsSharedUserIsForbidden(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->wordMapper->expects($this->never())->method('insert');

		$this->expectException(PermissionDeniedException::class);
		$this->service->addWord('fils', 1, ['sourceText' => 'apple', 'targetText' => 'pomme']);
	}

	public function testAddWordValidatesInput(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->wordMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->addWord('papa', 1, ['sourceText' => 'apple', 'targetText' => '   ']);
	}

	// --- updateWord ---

	public function testUpdateWordAsOwner(): void {
		$word = $this->word(7, 1);
		$this->wordMapper->method('find')->with(7)->willReturn($word);
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->wordMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Word $word): Word => $word);
		$this->lessonMapper->method('update')->willReturnCallback(static fn (Lesson $l): Lesson => $l);

		$result = $this->service->updateWord('papa', 7, [
			'sourceText' => 'cat',
			'targetText' => 'chat',
			'exampleSource' => '',
			'exampleTarget' => 'Un chat',
			'sortOrder' => '2',
		]);

		$this->assertSame('cat', $result['sourceText']);
		$this->assertSame('chat', $result['targetText']);
		$this->assertNull($result['exampleSource']);
		$this->assertSame('Un chat', $result['exampleTarget']);
		$this->assertSame(2, $result['sortOrder']);
	}

	public function testUpdateWordMissingThrowsNotFound(): void {
		$this->wordMapper->method('find')->with(99)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->updateWord('papa', 99, ['sourceText' => 'x']);
	}

	public function testUpdateWordWithInaccessibleLessonThrowsNotFound(): void {
		$this->wordMapper->method('find')->with(7)->willReturn($this->word(7, 1));
		$this->lessonMapper->method('find')->with(1)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->updateWord('papa', 7, ['sourceText' => 'x']);
	}

	public function testUpdateWordAsSharedUserIsForbidden(): void {
		$this->wordMapper->method('find')->with(7)->willReturn($this->word(7, 1));
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->wordMapper->expects($this->never())->method('update');

		$this->expectException(PermissionDeniedException::class);
		$this->service->updateWord('fils', 7, ['sourceText' => 'x']);
	}

	public function testUpdateWordValidatesInput(): void {
		$this->wordMapper->method('find')->with(7)->willReturn($this->word(7, 1));
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->wordMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->updateWord('papa', 7, ['targetText' => '']);
	}

	// --- deleteWord ---

	public function testDeleteWordOwnerRemovesProgressAndWord(): void {
		$word = $this->word(7, 1);
		$this->wordMapper->method('find')->with(7)->willReturn($word);
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->wordMapper->expects($this->once())->method('deleteProgressByWordIds')->with([7]);
		$this->wordMapper->expects($this->once())->method('delete')->with($word)->willReturn($word);
		$this->lessonMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Lesson $l): Lesson => $l);

		$this->service->deleteWord('papa', 7);
	}

	public function testDeleteWordAsSharedUserIsForbidden(): void {
		$this->wordMapper->method('find')->with(7)->willReturn($this->word(7, 1));
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->wordMapper->expects($this->never())->method('delete');

		$this->expectException(PermissionDeniedException::class);
		$this->service->deleteWord('fils', 7);
	}

	public function testDeleteWordMissingThrowsNotFound(): void {
		$this->wordMapper->method('find')->with(99)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->deleteWord('papa', 99);
	}

	// --- importWords ---

	public function testImportWordsInsertsParsedWordsAndReturnsReport(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$text = "EN\tFR\napple\tpomme\ncat\tchat\nligne invalide";
		$this->importParser->expects($this->once())->method('parse')->with($text)->willReturn([
			'words' => [
				['line' => 2, 'sourceText' => 'apple', 'targetText' => 'pomme'],
				['line' => 3, 'sourceText' => 'cat', 'targetText' => 'chat'],
			],
			'skipped' => [
				['line' => 1, 'reason' => 'en-tête'],
				['line' => 4, 'reason' => 'séparateur manquant'],
			],
		]);
		$this->wordMapper->method('nextSortOrder')->with(1)->willReturn(4);
		$inserted = [];
		$this->wordMapper->expects($this->exactly(2))->method('insert')->willReturnCallback(
			function (Word $word) use (&$inserted): Word {
				$word->setId(30 + count($inserted));
				$inserted[] = $word;
				return $word;
			}
		);
		$this->lessonMapper->expects($this->once())->method('update')
			->willReturnCallback(static fn (Lesson $l): Lesson => $l);

		$result = $this->service->importWords('papa', 1, $text);

		$this->assertSame([
			'imported' => 2,
			'skipped' => [
				['line' => 1, 'reason' => 'en-tête'],
				['line' => 4, 'reason' => 'séparateur manquant'],
			],
		], $result);
		$this->assertCount(2, $inserted);
		$this->assertSame(1, $inserted[0]->getLessonId());
		$this->assertSame('apple', $inserted[0]->getSourceText());
		$this->assertSame('pomme', $inserted[0]->getTargetText());
		$this->assertSame(4, $inserted[0]->getSortOrder());
		$this->assertNull($inserted[0]->getExampleSource());
		$this->assertSame(5, $inserted[1]->getSortOrder());
	}

	public function testImportWordsWithoutParsedWordsDoesNotTouchLesson(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->importParser->method('parse')->willReturn([
			'words' => [],
			'skipped' => [['line' => 1, 'reason' => 'en-tête']],
		]);
		$this->wordMapper->expects($this->never())->method('insert');
		$this->lessonMapper->expects($this->never())->method('update');

		$result = $this->service->importWords('papa', 1, "EN\tFR");

		$this->assertSame([
			'imported' => 0,
			'skipped' => [['line' => 1, 'reason' => 'en-tête']],
		], $result);
	}

	public function testImportWordsAsSharedUserIsForbidden(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1, 'papa'));
		$this->shareMapper->method('findOneByPair')->with('papa', 'fils')
			->willReturn($this->share('papa', 'fils'));
		$this->importParser->expects($this->never())->method('parse');
		$this->wordMapper->expects($this->never())->method('insert');

		$this->expectException(PermissionDeniedException::class);
		$this->service->importWords('fils', 1, "apple\tpomme");
	}

	public function testImportWordsPropagatesParserValidation(): void {
		$this->lessonMapper->method('find')->with(1)->willReturn($this->lesson(1));
		$this->importParser->method('parse')->willThrowException(new ValidationException('Le texte collé dépasse 500 lignes'));
		$this->wordMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->importWords('papa', 1, 'x');
	}

	public function testImportWordsMissingLessonThrowsNotFound(): void {
		$this->lessonMapper->method('find')->with(1)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(NotFoundException::class);
		$this->service->importWords('papa', 1, "apple\tpomme");
	}
}
