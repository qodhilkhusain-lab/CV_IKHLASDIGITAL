<?php
declare(strict_types=1);

// ---- Muat .env sederhana (di luar direktori public, sesuai SDD 7.3) ----
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v);
    }
}
function env(string $k, string $default = ''): string {
    return $_ENV[$k] ?? (getenv($k) !== false ? (string)getenv($k) : $default);
}

date_default_timezone_set('Asia/Jakarta');

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_NAME', 'dnzban_db'));
    $pdo = new PDO($dsn, env('DB_USER', 'dnz'), env('DB_PASS', 'dnzpass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

// ---- Respons & galat ----
class ApiError extends Exception {
    public function __construct(public int $http, public string $errCode, string $msg) { parent::__construct($msg); }
}
function fail(int $http, string $code, string $msg): never { throw new ApiError($http, $code, $msg); }
function ok($data = null, string $msg = 'OK', int $http = 200): never {
    http_response_code($http);
    echo json_encode(['status' => 'success', 'message' => $msg, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---- ID generator (<= 20 karakter) ----
function newId(string $prefix): string {
    return $prefix . '-' . strtoupper(base_convert((string)time(), 10, 36)) . strtoupper(bin2hex(random_bytes(2)));
}

// ---- JWT HS256 ----
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d(string $s): string { return base64_decode(strtr($s, '-_', '+/')); }
function jwtSecret(): string { return env('JWT_SECRET', 'ganti-rahasia-ini-di-env'); }
function jwtEncode(array $p): string {
    $h = b64u(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $b = b64u(json_encode($p));
    return "$h.$b." . b64u(hash_hmac('sha256', "$h.$b", jwtSecret(), true));
}
function jwtDecode(string $t): ?array {
    $parts = explode('.', $t);
    if (count($parts) !== 3) return null;
    [$h, $b, $s] = $parts;
    if (!hash_equals(b64u(hash_hmac('sha256', "$h.$b", jwtSecret(), true)), $s)) return null;
    $p = json_decode(b64d($b), true);
    return (is_array($p) && ($p['exp'] ?? 0) > time()) ? $p : null;
}

// ---- Autentikasi / RBAC (SDD 7.3) ----
function authUser(array $roles = []): array {
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', $hdr, $m)) fail(401, 'UNAUTHORIZED', 'Silakan login terlebih dahulu');
    $p = jwtDecode($m[1]);
    if (!$p) fail(401, 'UNAUTHORIZED', 'Sesi tidak valid atau kedaluwarsa');
    if ($roles && !in_array($p['role'], $roles, true)) fail(403, 'FORBIDDEN', 'Akses ditolak');
    return $p;
}

function body(): array {
    $raw = file_get_contents('php://input');
    $j = json_decode($raw ?: '', true);
    return is_array($j) ? $j : $_POST;
}

function rp(float|string $n): float { return (float)$n; }

function u8len(string $s): int { return (int)preg_match_all('/./us', $s); }
