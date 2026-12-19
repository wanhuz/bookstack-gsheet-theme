<?php

use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Permission;

const GSHEETS_TOKEN_DIR = '/config/keys/tokens';

class GsheetsNotConnected extends \RuntimeException {}

function gsheetsClient(): Client
{
    $client = new Client();
    $client->setAuthConfig('/config/keys/oauth-client.json');
    $client->setScopes([Drive::DRIVE_FILE]);
    $client->setRedirectUri(url('/gsheet/callback'));
    $client->setAccessType('offline');
    $client->setPrompt('consent');
    return $client;
}

function gsheetsTokenPath(int $userId): string
{
    return GSHEETS_TOKEN_DIR . "/{$userId}.json";
}

function gsheetsSaveToken(int $userId, array $token): void
{
    if (!is_dir(GSHEETS_TOKEN_DIR)) {
        mkdir(GSHEETS_TOKEN_DIR, 0700, true);
    }
    file_put_contents(gsheetsTokenPath($userId), json_encode($token));
    chmod(gsheetsTokenPath($userId), 0600);
}

function createSheet(int $userId, string $title, ?string $folderId = null): array
{
    $path = gsheetsTokenPath($userId);
    if (!is_file($path)) {
        throw new GsheetsNotConnected();
    }

    $client = gsheetsClient();
    $token = json_decode(file_get_contents($path), true);
    $client->setAccessToken($token);

    if ($client->isAccessTokenExpired()) {
        if (empty($token['refresh_token'])) {
            throw new GsheetsNotConnected();
        }
        $new = $client->fetchAccessTokenWithRefreshToken($token['refresh_token']);
        if (isset($new['error'])) {
            throw new GsheetsNotConnected(); // revoked or expired: reconnect
        }
        $token = array_merge($token, $new);
        gsheetsSaveToken($userId, $token);
        $client->setAccessToken($token);
    }

    $drive = new Drive($client);

    $meta = ['name' => $title, 'mimeType' => 'application/vnd.google-apps.spreadsheet'];
    if ($folderId) {
        $meta['parents'] = [$folderId];
    }
    $file = $drive->files->create(new DriveFile($meta), ['fields' => 'id,webViewLink']);

    $drive->permissions->create($file->id, new Permission([
        'type' => 'anyone',
        'role' => 'writer',
    ]));

    return [
        'id'    => $file->id,
        'url'   => $file->webViewLink,
        'embed' => "https://docs.google.com/spreadsheets/d/{$file->id}/edit?embedded=true",
    ];
}

?>
