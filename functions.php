<?php

use BookStack\Entities\Models\Book;
use BookStack\Entities\Models\Chapter;
use BookStack\Entities\Repos\PageRepo;
use BookStack\Facades\Theme;
use BookStack\Theming\ThemeEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/gsheets.php';

Theme::listen(ThemeEvents::ROUTES_REGISTER_WEB_AUTH, function () {

    Route::post('/gsheet/create', function (Request $request) {
        try {
            $data = $request->validate([
                'type'        => 'required|in:book,chapter',
                'id'          => 'required|integer',
                'name'        => 'nullable|string|max:150',
                'return_path' => 'nullable|string|max:500',
            ]);

            $parent = $data['type'] === 'book'
                ? Book::visible()->findOrFail($data['id'])
                : Chapter::visible()->findOrFail($data['id']);

            if (!userCan('page-create', $parent)) {
                return response()->json(['error' => 'Not allowed'], 403);
            }

            $title = $data['name'] ?: 'New sheet';

            try {
                $sheet = createSheet(user()->id, "{$title}");
            } catch (GsheetsNotConnected $e) {
                return response()->json([
                    'connect' => '/gsheet/connect?return=' . urlencode('/' . ($data['return_path'] ?? '')),
                ]);
            }

            $html = '<p><iframe src="' . e($sheet['embed']) . '" width="100%" height="600"></iframe></p>';

            $pages = app(PageRepo::class);
            $draft = $pages->getNewDraftPage($parent);
            $page  = $pages->publishDraft($draft, ['name' => $title, 'html' => $html]);

            return response()->json(['url' => $page->getUrl()]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Log::error('gsheet create failed: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    });

    Route::get('/gsheet/connect', function (Request $request) {
        $return = (string) $request->query('return', '/');
        if (!str_starts_with($return, '/') || str_starts_with($return, '//')) {
            $return = '/';
        }
        $state = bin2hex(random_bytes(16));
        session(['gsheet_state' => $state, 'gsheet_return' => $return]);

        $client = gsheetsClient();
        $client->setState($state);
        return redirect($client->createAuthUrl());
    });

    Route::get('/gsheet/callback', function (Request $request) {
        $expected = (string) session()->pull('gsheet_state', '');
        $return = session()->pull('gsheet_return', '/');

        if ($expected === '' || !hash_equals($expected, (string) $request->query('state'))) {
            abort(403);
        }
        if ($request->query('error') || !$request->query('code')) {
            return redirect($return);
        }

        $token = gsheetsClient()->fetchAccessTokenWithAuthCode($request->query('code'));
        if (isset($token['error'])) {
            \Log::error('gsheet oauth failed: ' . json_encode($token));
            return redirect($return);
        }

        gsheetsSaveToken(user()->id, $token);
        return redirect($return);
    });
});
