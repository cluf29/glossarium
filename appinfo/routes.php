<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Glossarium contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		// Lessons and words
		['name' => 'lesson#index',   'url' => '/api/v1/lessons',            'verb' => 'GET'],
		['name' => 'lesson#create',  'url' => '/api/v1/lessons',            'verb' => 'POST'],
		['name' => 'lesson#show',    'url' => '/api/v1/lessons/{id}',       'verb' => 'GET'],
		['name' => 'lesson#update',  'url' => '/api/v1/lessons/{id}',       'verb' => 'PATCH'],
		['name' => 'lesson#destroy', 'url' => '/api/v1/lessons/{id}',       'verb' => 'DELETE'],
		['name' => 'lesson#addWord', 'url' => '/api/v1/lessons/{id}/words', 'verb' => 'POST'],
		['name' => 'lesson#import',  'url' => '/api/v1/lessons/{id}/import', 'verb' => 'POST'],
		['name' => 'word#update',    'url' => '/api/v1/words/{id}',         'verb' => 'PATCH'],
		['name' => 'word#destroy',   'url' => '/api/v1/words/{id}',         'verb' => 'DELETE'],

		// Notebook sharing
		['name' => 'share#index',   'url' => '/api/v1/shares',           'verb' => 'GET'],
		['name' => 'share#create',  'url' => '/api/v1/shares',           'verb' => 'POST'],
		['name' => 'share#destroy', 'url' => '/api/v1/shares/{userId}',  'verb' => 'DELETE'],

		// Home, quiz sessions and progress
		['name' => 'home#index',      'url' => '/api/v1/home',                  'verb' => 'GET'],
		['name' => 'session#create',  'url' => '/api/v1/sessions',              'verb' => 'POST'],
		['name' => 'session#show',    'url' => '/api/v1/sessions/{id}',         'verb' => 'GET'],
		['name' => 'session#answer',  'url' => '/api/v1/sessions/{id}/answers', 'verb' => 'POST'],
		['name' => 'exam#create',     'url' => '/api/v1/lessons/{id}/exam',     'verb' => 'POST'],
		['name' => 'progress#index',  'url' => '/api/v1/progress',              'verb' => 'GET'],
	],
];
