<?php
declare(strict_types=1);

/**
 * SSP_UP PHP API Front Controller (for IIS + PHP + MariaDB).
 * Drop-in replacement for the ASP.NET Core SSP_UP.dll backend.
 *
 * Routed by IIS web.config: ^api/(.*)$ -> api/index.php?__route={R:1}
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../src/Db.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/Projector.php';

function sendJson(int $status, $data, array $extraHeaders = []): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    foreach ($extraHeaders as $k => $v) {
        header($k . ': ' . $v);
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        sendJson(400, ['error' => 'body is not JSON']);
    }
    $obj = json_decode($raw, false);
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendJson(400, ['error' => 'body is not JSON']);
    }
    if (!is_object($obj)) {
        sendJson(400, ['error' => 'body must be a JSON object']);
    }
    return (array)$obj;
}

function getRoute(): string
{
    if (isset($_GET['__route'])) {
        return trim((string)$_GET['__route'], '/');
    }
    // Fallback if called without __route query param
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $pos = strpos($uriPath, '/api/');
    if ($pos !== false) {
        return trim(rawurldecode(substr($uriPath, $pos + 5)), '/');
    }
    return '';
}

function getIfNoneMatch(): string
{
    if (!empty($_SERVER['HTTP_IF_NONE_MATCH'])) {
        return trim((string)$_SERVER['HTTP_IF_NONE_MATCH']);
    }
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $k => $v) {
            if (strtolower((string)$k) === 'if-none-match') {
                return trim((string)$v);
            }
        }
    }
    return '';
}

// Load config
$configPath = __DIR__ . '/../config.php';
if (!is_file($configPath)) {
    sendJson(500, ['ok' => false, 'error' => 'Missing config.php']);
}
$config = require $configPath;

try {
    $db = new Db($config['db'] ?? []);
    $auth = new Auth($db, $config['auth'] ?? []);
    $enableProjection = !empty($config['enable_projection']);
} catch (Throwable $e) {
    error_log('SSP_UP DB connection error: ' . $e->getMessage());
    sendJson(500, ['ok' => false, 'error' => 'Database connection failed']);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$route = getRoute();

try {
    // 1. GET /api/health
    if ($route === 'health' && $method === 'GET') {
        $ver = $db->getVersion();
        sendJson(200, [
            'ok'       => true,
            'provider' => 'MariaDB',
            'version'  => $ver,
        ]);
    }

    // 2. GET /api/auth.js
    if ($route === 'auth.js' && $method === 'GET') {
        $users = $auth->loadUsers();
        $required = $auth->isLoginRequired($users);
        $me = $auth->currentUser($users);

        http_response_code(200);
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        $payload = json_encode([
            'required' => $required,
            'me'       => $me,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        echo 'window.SSP_AUTH=' . $payload . ';';
        exit;
    }

    // 3. POST /api/login
    if ($route === 'login' && $method === 'POST') {
        $body = readJsonBody();
        $user = (string)($body['user'] ?? '');
        $pass = (string)($body['password'] ?? '');
        $me = $auth->login($user, $pass);
        if ($me === null) {
            sendJson(401, ['ok' => false]);
        }
        sendJson(200, ['ok' => true]);
    }

    // 4. POST /api/logout
    if ($route === 'logout' && $method === 'POST') {
        $auth->clearLoginCookie();
        sendJson(200, ['ok' => true]);
    }

    // 5. POST /api/verify-admin
    if ($route === 'verify-admin' && $method === 'POST') {
        $body = readJsonBody();
        $pass = (string)($body['password'] ?? '');
        $ok = $auth->verifyAnyAdmin($pass);
        sendJson(200, ['ok' => $ok]);
    }

    // 6. POST /api/users/{id}/password
    if (preg_match('#^users/([^/]+)/password$#', $route, $m) === 1 && $method === 'POST') {
        $users = $auth->loadUsers();
        $wasRequired = $auth->isLoginRequired($users);
        if (!$auth->isAdmin($users)) {
            $me = $auth->currentUser($users);
            sendJson($me === null ? 401 : 403, ['error' => 'forbidden']);
        }

        $id = $m[1];
        if (!Db::isValidDocId($id)) {
            sendJson(400, ['error' => 'bad id']);
        }

        $body = readJsonBody();
        $password = (string)($body['password'] ?? '');
        if ($password === '') {
            sendJson(400, ['error' => 'empty password']);
        }

        $existingRaw = $db->getDocJson('users', $id);
        $doc = $existingRaw !== null ? json_decode($existingRaw, true) : [];
        if (!is_array($doc)) {
            $doc = [];
        }

        if (isset($body['user'])) {
            $doc['user'] = trim((string)$body['user']);
        }
        if (isset($body['role'])) {
            $doc['role'] = ((string)$body['role'] === 'admin') ? 'admin' : 'teacher';
        } elseif (!isset($doc['role'])) {
            $doc['role'] = 'teacher';
        }

        $hashed = Auth::hashPassword($password);
        $doc['salt'] = $hashed['salt'];
        $doc['hash'] = $hashed['hash'];
        $doc['teacher'] = $id;

        $json = json_encode((object)$doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $db->upsertDoc('users', $id, (string)$json);

        if ($enableProjection) {
            try {
                (new Projector($db))->rebuild();
            } catch (Throwable $pe) {
                error_log('SSP_UP projection failed: ' . $pe->getMessage());
            }
        }

        $signedIn = false;
        if (!$wasRequired && $doc['role'] === 'admin' && !empty($doc['user'])) {
            $auth->setLoginCookie($id);
            $signedIn = true;
        }

        sendJson(200, ['ok' => true, 'signedIn' => $signedIn]);
    }

    // 7. GET /api/docs
    if ($route === 'docs' && $method === 'GET') {
        $users = $auth->loadUsers();
        if ($auth->isLoginRequired($users) && $auth->currentUser($users) === null) {
            sendJson(401, ['error' => 'unauthorized']);
        }

        $ver = $db->getVersion();
        $etag = '"' . $ver . '"';
        $inm = getIfNoneMatch();
        if ($inm !== '' && ($inm === $etag || $inm === 'W/' . $etag)) {
            http_response_code(304);
            header('ETag: ' . $etag);
            header('Cache-Control: no-cache');
            exit;
        }

        $rows = $db->getAllDocs();
        $entries = [];
        foreach ($rows as $row) {
            $col = (string)$row['Col'];
            $docId = (string)$row['DocId'];
            $keyJson = json_encode($col . '/' . $docId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($col === 'users') {
                // Never leak password hashes or salts to browsers
                $u = json_decode((string)$row['Json'], true);
                if (!is_array($u)) {
                    $u = [];
                }
                unset($u['salt']);
                if (!empty($u['hash'])) {
                    $u['hash'] = '*';
                } else {
                    $u['hash'] = '';
                }
                $valJson = json_encode((object)$u, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                // Emit raw stored JSON to preserve {} vs [] fidelity
                $valJson = (string)$row['Json'];
            }

            $entries[] = $keyJson . ':' . $valJson;
        }

        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('ETag: ' . $etag);
        header('Cache-Control: no-cache');
        header('X-Content-Type-Options: nosniff');
        echo '{"v":' . $ver . ',"docs":{' . implode(',', $entries) . '}}';
        exit;
    }

    // 8. PUT / DELETE /api/docs/{col}/{id}
    if (preg_match('#^docs/([^/]+)/(.+)$#', $route, $m) === 1 && ($method === 'PUT' || $method === 'DELETE')) {
        $users = $auth->loadUsers();
        if (!$auth->isAdmin($users)) {
            $me = $auth->currentUser($users);
            sendJson($me === null ? 401 : 403, ['error' => 'forbidden']);
        }

        $col = $m[1];
        $docId = $m[2];
        if (!Db::isValidCollection($col) || !Db::isValidDocId($docId)) {
            sendJson(400, ['error' => 'unknown collection or bad id']);
        }

        if ($method === 'PUT') {
            $raw = file_get_contents('php://input');
            if ($raw === false || trim($raw) === '') {
                sendJson(400, ['error' => 'body is not JSON']);
            }
            $obj = json_decode($raw, false);
            if (json_last_error() !== JSON_ERROR_NONE) {
                sendJson(400, ['error' => 'body is not JSON']);
            }
            if (!is_object($obj)) {
                sendJson(400, ['error' => 'body must be a JSON object']);
            }

            if ($col === 'users') {
                // Preserve real hash & salt stored in DB; passwords can only be changed via /api/users/{id}/password
                $existingRaw = $db->getDocJson('users', $docId);
                $existing = $existingRaw !== null ? json_decode($existingRaw, false) : null;
                $obj->hash = (is_object($existing) && !empty($existing->hash)) ? (string)$existing->hash : '';
                if (is_object($existing) && isset($existing->salt) && $existing->salt !== '') {
                    $obj->salt = (string)$existing->salt;
                } else {
                    unset($obj->salt);
                }
                $obj->role = (isset($obj->role) && $obj->role === 'admin') ? 'admin' : 'teacher';
                $obj->teacher = $docId;
                $toStore = (string)json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $toStore = (string)json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            $ver = $db->upsertDoc($col, $docId, $toStore);
        } else {
            $ver = $db->deleteDoc($col, $docId);
        }

        if ($enableProjection) {
            try {
                (new Projector($db))->rebuild();
            } catch (Throwable $pe) {
                error_log('SSP_UP projection failed: ' . $pe->getMessage());
            }
        }

        sendJson(200, ['v' => $ver]);
    }

    // 9. POST /api/projection (admin-only manual rebuild)
    if ($route === 'projection' && ($method === 'POST' || $method === 'GET')) {
        $users = $auth->loadUsers();
        if (!$auth->isAdmin($users)) {
            $me = $auth->currentUser($users);
            sendJson($me === null ? 401 : 403, ['error' => 'forbidden']);
        }
        $rows = (new Projector($db))->rebuild();
        sendJson(200, ['ok' => true, 'rows' => $rows]);
    }

    sendJson(404, ['error' => 'not found']);
} catch (Throwable $e) {
    error_log('SSP_UP API error [' . $method . ' ' . $route . ']: ' . $e->getMessage());
    sendJson(500, ['error' => 'internal server error']);
}
