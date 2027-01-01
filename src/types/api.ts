/*!
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

export type LessonRole = 'owner' | 'shared'

export interface Word {
	id: number
	lessonId: number
	sourceText: string
	targetText: string
	exampleSource: string | null
	exampleTarget: string | null
	sortOrder: number
	createdAt: string | null
	// Present on lesson detail responses (learner progress for this word).
	box?: number
	dueDate?: string | null
	lastReviewedAt?: string | null
	correctCount?: number
	wrongCount?: number
	seen?: boolean
}

export interface LessonSummary {
	id: number
	// Present for owned lessons, omitted by the server for shared lessons.
	ownerUserId?: string
	title: string
	description: string | null
	sourceLang: string
	targetLang: string
	sortOrder: number
	createdAt: string | null
	updatedAt: string | null
	role: LessonRole
	wordCount: number
}

export interface LessonDetail extends LessonSummary {
	words: Word[]
}

export interface LessonInput {
	title: string
	description?: string | null
	sourceLang?: string
	targetLang?: string
	sortOrder?: number
}

export interface WordInput {
	sourceText: string
	targetText: string
	exampleSource?: string | null
	exampleTarget?: string | null
	sortOrder?: number
}

export interface SkippedLine {
	line: number
	reason: string
}

export interface ImportResult {
	imported: number
	skipped: SkippedLine[]
}

export interface ShareEntry {
	userId: string
	// Returned by the list endpoint; omitted on the POST /shares response.
	displayName?: string
	createdAt: string | null
}

export interface ApiError {
	status: number
	message: string
}

// Learner path: home, quiz sessions and progress

export type BoxCounts = Record<number, number>

export type ExerciseKind = 'qcm' | 'typing' | 'dictation'

export type QuestionDirection = 'en_fr' | 'fr_en'

export type SessionKind = 'daily' | 'exam'

export interface QuestionOption {
	wordId: number
	text: string
}

export interface QuizQuestion {
	wordId: number
	exercise: ExerciseKind
	direction: QuestionDirection
	prompt: string
	// Dictation only: canonical English word handed to the TTS engine, never
	// displayed on screen.
	spokenText?: string
	options?: QuestionOption[]
	index: number
	total: number
}

export interface GamificationBadge {
	id: string
	title: string
	emoji: string
	unlocked: boolean
}

export interface GamificationSnapshot {
	xp: number
	level: number
	levelName: string
	levelMinXp: number
	nextLevelXp: number | null
	streak: number
	bestStreak: number
	daysActive: number
	sessionsFinished: number
	lessonsValidated: number
	badges: GamificationBadge[]
}

export interface ExamSummary {
	lessonId: number | null
	lessonTitle: string | null
	percent: number
	required: number
	passPercent: number
	passed: boolean
	alreadyValidated: boolean
}

export interface SessionSummary {
	total: number
	firstTryCorrect: number
	wrongWords: Array<{
		wordId: number
		sourceText: string
		targetText: string
	}>
	xpGained?: number
	gamification?: GamificationSnapshot
	exam?: ExamSummary
}

export interface ExamInfo {
	passPercent: number
	required: number
	total: number
}

export interface SessionStart {
	sessionId: number | null
	question: QuizQuestion | null
}

export interface ExamStart {
	sessionId: number
	lessonId: number
	lessonTitle: string
	question: QuizQuestion | null
	exam: ExamInfo
}

export interface SessionState {
	sessionId: number
	kind?: SessionKind
	finished: boolean
	question: QuizQuestion | null
	index: number
	total: number
	lessonId?: number | null
	lessonTitle?: string | null
	summary?: SessionSummary
}

export interface AnswerInput {
	wordId: number
	answer: number | string
}

export interface AnswerResult {
	correct: boolean
	expected: string
	next: QuizQuestion | null
	summary?: SessionSummary
}

export interface HomeCurrentLesson {
	id: number
	title: string
	role: LessonRole
	seen: number
	total: number
}

export interface ExamReady {
	lessonId: number
	title: string
	open: boolean
}

export interface HomeGate {
	lessonId: number
	title: string
	open: boolean
	canRetry: boolean
	retryFrom: string | null
}

export interface HomeSummary {
	dueToday: number
	newAvailable: number
	currentLesson: HomeCurrentLesson | null
	totals: {
		lessons: number
		words: number
		seen: number
		dueToday: number
		mastered: number
		byBox: BoxCounts
	}
	openSession: SessionState | null
	upToDate: boolean
	examReady?: ExamReady | null
	gate?: HomeGate | null
	gamification?: GamificationSnapshot
}

export interface LessonExamStatus {
	unlocked: boolean
	locked?: boolean
	open: boolean
	validated: boolean
	validatedAt: string | null
	attempts: number
	lastPercent: number | null
	lastAttemptAt: string | null
	bestPercent: number | null
	canRetry: boolean
	retryFrom: string | null
	required: number
	passPercent: number
}

export interface LessonProgress {
	lessonId: number
	title: string
	role: LessonRole
	total: number
	seen: number
	dueToday: number
	mastered: number
	byBox: BoxCounts
	exam?: LessonExamStatus
}

export interface ProgressSummary {
	lessons: LessonProgress[]
	totals: {
		total: number
		seen: number
		dueToday: number
		mastered: number
		byBox: BoxCounts
	}
}
