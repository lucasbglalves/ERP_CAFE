<?php

declare(strict_types=1);

function env(string $key, ?string $default = null): ?string {
  $v = getenv($key);
  if ($v === false || $v === '') return $default;
  return $v;
}

function db(): PDO {
  static $pdo = null;
  if ($pdo instanceof PDO) return $pdo;

  $host = env('DB_HOST', '127.0.0.1');
  $port = env('DB_PORT', '3306');
  $name = env('DB_NAME', 'erp_cafe');
  $user = env('DB_USER', 'root');
  $pass = env('DB_PASSWORD', '');

  $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
  $pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  return $pdo;
}

function json_response(mixed $data, int $status = 200): never {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function read_json_body(): array {
  $raw = file_get_contents('php://input');
  if ($raw === false || trim($raw) === '') return [];
  $data = json_decode($raw, true);
  return is_array($data) ? $data : [];
}

function cors(): void {
  header('Access-Control-Allow-Origin: *');
  header('Access-Control-Allow-Methods: GET,POST,PATCH,PUT,DELETE,OPTIONS');
  header('Access-Control-Allow-Headers: Content-Type, X-User-Id');
  if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
  }
}

function ensure_upload_dir(string $dir): void {
  if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
  }
}

function today_plus_days(int $days): string {
  $d = new DateTimeImmutable('now');
  $d2 = $d->modify("+{$days} days");
  return $d2->format('Y-m-d');
}

function headers_lower(): array {
  $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
  $out = [];
  foreach ($headers as $k => $v) $out[strtolower((string)$k)] = $v;
  return $out;
}

function current_user(PDO $pdo): ?array {
  $h = headers_lower();
  $id = isset($h['x-user-id']) ? (int)$h['x-user-id'] : 0;
  if ($id <= 0) return null;
  $stmt = $pdo->prepare("SELECT id_usuario, nome, email, perfil, id_setor FROM usuarios WHERE id_usuario=?");
  $stmt->execute([$id]);
  $u = $stmt->fetch();
  return $u ?: null;
}

function require_user(PDO $pdo): array {
  $u = current_user($pdo);
  if (!$u) json_response(['error' => 'não autenticado (envie header X-User-Id)'], 401);
  return $u;
}

function require_role(array $user, array $roles): void {
  if (!in_array($user['perfil'] ?? null, $roles, true)) {
    json_response(['error' => 'sem permissão'], 403);
  }
}

function column_exists(PDO $pdo, string $table, string $column): bool {
  static $cache = [];
  $key = strtolower($table . '.' . $column);
  if (array_key_exists($key, $cache)) return (bool)$cache[$key];
  $dbName = $pdo->query("SELECT DATABASE() as db")->fetch()['db'] ?? null;
  if (!$dbName) return false;
  $stmt = $pdo->prepare("SELECT COUNT(*) as c
                           FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = ?
                            AND TABLE_NAME = ?
                            AND COLUMN_NAME = ?");
  $stmt->execute([$dbName, $table, $column]);
  $cache[$key] = ((int)($stmt->fetch()['c'] ?? 0)) > 0;
  return (bool)$cache[$key];
}

function table_exists(PDO $pdo, string $table): bool {
  static $cache = [];
  $key = strtolower($table);
  if (array_key_exists($key, $cache)) return (bool)$cache[$key];
  $dbName = $pdo->query("SELECT DATABASE() as db")->fetch()['db'] ?? null;
  if (!$dbName) return false;
  $stmt = $pdo->prepare("SELECT COUNT(*) as c
                           FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = ?
                            AND TABLE_NAME = ?");
  $stmt->execute([$dbName, $table]);
  $cache[$key] = ((int)($stmt->fetch()['c'] ?? 0)) > 0;
  return (bool)$cache[$key];
}

function require_integration_key(): void {
  // Modo simplificado para trabalhos acadêmicos:
  // integração sem validação de chave para facilitar entre grupos.
  return;
}

