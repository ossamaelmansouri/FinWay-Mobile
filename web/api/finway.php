<?php
/**
 * API de la version web de FinWay : enregistre les données dans le MySQL de XAMPP (base finway_web).
 *   GET  finway.php?action=ping   -> état de la base
 *   GET  finway.php?action=load   -> toutes les données
 *   POST finway.php?action=save   -> { upsert: {collection: [objets]}, remove: {collection: [ids]}, settings: {cle: valeur} }
 *   POST finway.php?action=reset  -> vide toutes les tables
 * Comptes (trajets réguliers privés, session PHP) :
 *   auth_register, auth_login, auth_logout, auth_me ; reg_list, reg_save, reg_delete (seulement ses propres trajets)
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

$cfg = require __DIR__ . '/config.php';
try {
    $server = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    reply(503, ['ok' => false, 'error' => 'MySQL injoignable : démarrez MySQL dans le panneau XAMPP.', 'detail' => $e->getMessage()]);
}

// Création automatique de la base et des tables au premier appel
$db = $cfg['database'];
$exists = $server->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $server->quote($db) . " AND table_name = 'settings'")->fetchColumn();
if (!$exists) {
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $sql = str_replace('finway_web', $db, $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $server->exec($stmt);
}
$pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname=$db;charset=utf8mb4", $cfg['user'], $cfg['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("CREATE TABLE IF NOT EXISTS accounts (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS regular_trips (
  id VARCHAR(16) NOT NULL PRIMARY KEY,
  account_id INT NOT NULL,
  data LONGTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_reg_account (account_id),
  CONSTRAINT fk_reg_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// ---------------------------------------------------------------- comptes (trajets réguliers privés)
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_name('FINWAYSESS');
session_start();
function me_account(): ?array { return isset($_SESSION['account_id']) ? ['id' => $_SESSION['account_id'], 'username' => $_SESSION['username']] : null; }
function body_json(): array { $b = json_decode(file_get_contents('php://input'), true); return is_array($b) ? $b : []; }
function need_account(): array { $a = me_account(); if (!$a) reply(401, ['ok' => false, 'error' => 'Connectez-vous d’abord.']); return $a; }
function sign_in(array $acc): void { session_regenerate_id(true); $_SESSION['account_id'] = (int) $acc['id']; $_SESSION['username'] = $acc['username']; unset($_SESSION['fails'], $_SESSION['lock_until']); }

$act = $_GET['action'] ?? 'ping';
if ($act === 'auth_me') reply(200, ['ok' => true, 'account' => me_account() ? ['username' => me_account()['username']] : null]);
if ($act === 'auth_register' || $act === 'auth_login') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['ok' => false, 'error' => 'POST attendu']);
    $b = body_json(); $u = trim((string) ($b['username'] ?? '')); $pw = (string) ($b['password'] ?? '');
    if ($act === 'auth_register') {
        if (!preg_match('/^[\p{L}\p{N}_.\- ]{3,40}$/u', $u)) reply(400, ['ok' => false, 'error' => 'Nom d’utilisateur : 3 à 40 lettres ou chiffres.']);
        if (mb_strlen($pw) < 6) reply(400, ['ok' => false, 'error' => 'Mot de passe : 6 caractères au minimum.']);
        try {
            $pdo->prepare('INSERT INTO accounts (username, password_hash) VALUES (?, ?)')->execute([$u, password_hash($pw, PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') reply(409, ['ok' => false, 'error' => 'Ce nom d’utilisateur est déjà pris.']);
            throw $e;
        }
        sign_in(['id' => $pdo->lastInsertId(), 'username' => $u]);
        reply(200, ['ok' => true, 'account' => ['username' => $u]]);
    }
    // connexion : 5 essais ratés -> attente d'une minute
    if (($_SESSION['lock_until'] ?? 0) > time()) reply(429, ['ok' => false, 'error' => 'Trop d’essais. Réessayez dans une minute.']);
    $st = $pdo->prepare('SELECT id, username, password_hash FROM accounts WHERE username = ?'); $st->execute([$u]); $acc = $st->fetch();
    if (!$acc || !password_verify($pw, $acc['password_hash'])) {
        $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
        if ($_SESSION['fails'] >= 5) { $_SESSION['lock_until'] = time() + 60; $_SESSION['fails'] = 0; }
        reply(401, ['ok' => false, 'error' => 'Nom d’utilisateur ou mot de passe incorrect.']);
    }
    sign_in($acc);
    reply(200, ['ok' => true, 'account' => ['username' => $acc['username']]]);
}
if ($act === 'auth_logout') { $_SESSION = []; session_destroy(); reply(200, ['ok' => true]); }
if ($act === 'reg_list') {
    $a = need_account();
    $st = $pdo->prepare('SELECT data FROM regular_trips WHERE account_id = ? ORDER BY updated_at DESC'); $st->execute([$a['id']]);
    reply(200, ['ok' => true, 'trips' => array_map(fn($r) => json_decode($r['data'], true), $st->fetchAll())]);
}
if ($act === 'reg_save') {
    $a = need_account(); $t = body_json()['trip'] ?? null;
    if (!is_array($t) || empty($t['id'])) reply(400, ['ok' => false, 'error' => 'Trajet invalide']);
    $st = $pdo->prepare('SELECT account_id FROM regular_trips WHERE id = ?'); $st->execute([$t['id']]); $owner = $st->fetchColumn();
    if ($owner !== false && (int) $owner !== $a['id']) reply(403, ['ok' => false, 'error' => 'Ce trajet ne vous appartient pas.']);
    $t['owner'] = $a['username'];
    $pdo->prepare('INSERT INTO regular_trips (id, account_id, data) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data)')
        ->execute([mb_substr((string) $t['id'], 0, 16), $a['id'], json_encode($t, JSON_UNESCAPED_UNICODE)]);
    reply(200, ['ok' => true]);
}
if ($act === 'reg_delete') {
    $a = need_account(); $id = (string) (body_json()['id'] ?? '');
    $st = $pdo->prepare('DELETE FROM regular_trips WHERE id = ? AND account_id = ?'); $st->execute([$id, $a['id']]);
    if (!$st->rowCount()) reply(403, ['ok' => false, 'error' => 'Ce trajet ne vous appartient pas.']);
    reply(200, ['ok' => true]);
}

/** ms (JavaScript) -> DATETIME */
function dt($ms): ?string { return is_numeric($ms) && $ms > 0 ? gmdate('Y-m-d H:i:s', (int) floor($ms / 1000)) : null; }
function str($v, int $max = 255): ?string { return $v === null || is_array($v) ? null : mb_substr((string) $v, 0, $max); }
function int_or_null($v): ?int { return is_numeric($v) ? (int) round((float) $v) : null; }

/** Collections du navigateur -> tables et colonnes */
$COLLECTIONS = [
    'trips' => ['table' => 'trips', 'cols' => fn($o) => [
        'driver' => str($o['driver'] ?? '', 40), 'city' => str($o['city'] ?? null, 40), 'type' => str($o['type'] ?? '', 20),
        'status' => str($o['status'] ?? 'open', 20), 'from_place' => str($o['from'] ?? null, 150), 'to_place' => str($o['to'] ?? null, 150),
        'departure_at' => dt($o['at'] ?? null), 'seats_total' => int_or_null($o['seatsTotal'] ?? null), 'seats_left' => int_or_null($o['seatsLeft'] ?? null),
        'price' => int_or_null($o['price'] ?? null), 'locked_price' => empty($o['locked']) ? 0 : 1,
    ]],
    'reqs' => ['table' => 'requests', 'cols' => fn($o) => [
        'trip_id' => str($o['trip'] ?? '', 16), 'requester' => str($o['requester'] ?? '', 40), 'driver' => str($o['driver'] ?? '', 40),
        'type' => str($o['type'] ?? 'passenger', 20), 'status' => str($o['status'] ?? 'pending', 20),
        'proposed_price' => int_or_null($o['proposed'] ?? null), 'agreed_price' => int_or_null($o['agreed'] ?? null), 'payment' => str($o['pay'] ?? null, 20),
    ]],
    'convs' => ['table' => 'conversations', 'cols' => fn($o) => ['request_id' => str($o['req'] ?? null, 16), 'title' => str($o['title'] ?? null)]],
    'notifs' => ['table' => 'notifications', 'cols' => fn($o) => [
        'recipient' => str($o['to'] ?? 'me', 40), 'title' => str($o['title'] ?? ''), 'body' => str($o['body'] ?? null, 65000),
        'is_read' => empty($o['read']) ? 0 : 1, 'created_at' => dt($o['at'] ?? null),
    ]],
    'parcels' => ['table' => 'parcels', 'cols' => fn($o) => [
        'name' => str($o['name'] ?? null, 150), 'size' => str($o['size'] ?? null, 10), 'status' => str($o['status'] ?? 'draft', 20),
        'recipient_name' => str($o['rname'] ?? null, 120), 'recipient_phone' => str($o['rphone'] ?? null, 30),
    ]],
    'anns' => ['table' => 'announcements', 'cols' => fn($o) => ['label' => str($o['label'] ?? null), 'matched' => empty($o['matched']) ? 0 : 1]],
];

$action = $_GET['action'] ?? 'ping';

if ($action === 'ping') {
    $counts = [];
    foreach ($COLLECTIONS as $c) $counts[$c['table']] = (int) $pdo->query("SELECT COUNT(*) FROM {$c['table']}")->fetchColumn();
    reply(200, ['ok' => true, 'database' => $db, 'server' => $pdo->query('SELECT VERSION()')->fetchColumn(), 'rows' => $counts]);
}

if ($action === 'load') {
    $out = [];
    foreach ($COLLECTIONS as $key => $c) {
        $out[$key] = [];
        foreach ($pdo->query("SELECT data FROM {$c['table']}") as $row) $out[$key][] = json_decode($row['data'], true);
    }
    // messages des conversations
    $msgs = [];
    foreach ($pdo->query('SELECT conversation_id, data FROM messages ORDER BY conversation_id, position') as $m) $msgs[$m['conversation_id']][] = json_decode($m['data'], true);
    foreach ($out['convs'] as &$conv) $conv['msgs'] = $msgs[$conv['id']] ?? [];
    unset($conv);
    $out['settings'] = [];
    foreach ($pdo->query('SELECT k, v FROM settings') as $s) $out['settings'][$s['k']] = json_decode($s['v'], true);
    reply(200, ['ok' => true] + $out);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['ok' => false, 'error' => 'POST attendu']);

if ($action === 'reset') {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['messages', 'conversations', 'requests', 'trips', 'notifications', 'parcels', 'announcements', 'settings', 'regular_trips', 'accounts'] as $t) $pdo->exec("TRUNCATE TABLE $t");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    reply(200, ['ok' => true]);
}

if ($action !== 'save') reply(400, ['ok' => false, 'error' => 'action inconnue']);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) reply(400, ['ok' => false, 'error' => 'JSON invalide']);

$pdo->beginTransaction();
try {
    $written = 0;
    foreach ($in['upsert'] ?? [] as $key => $items) {
        if (!isset($COLLECTIONS[$key]) || !is_array($items)) continue;
        $c = $COLLECTIONS[$key];
        foreach ($items as $o) {
            if (!is_array($o) || empty($o['id'])) continue;
            $msgs = null;
            if ($key === 'convs') { $msgs = $o['msgs'] ?? []; unset($o['msgs']); }
            $cols = ['id' => str($o['id'], 16)] + ($c['cols'])($o) + ['data' => json_encode($o, JSON_UNESCAPED_UNICODE)];
            $names = array_keys($cols);
            $sql = "INSERT INTO {$c['table']} (" . implode(',', $names) . ') VALUES (' . implode(',', array_map(fn($n) => ":$n", $names)) . ')'
                 . ' ON DUPLICATE KEY UPDATE ' . implode(',', array_map(fn($n) => "$n = VALUES($n)", array_slice($names, 1)));
            $pdo->prepare($sql)->execute($cols);
            if ($msgs !== null) {
                $pdo->prepare('DELETE FROM messages WHERE conversation_id = ?')->execute([$o['id']]);
                $ins = $pdo->prepare('INSERT INTO messages (conversation_id, position, sender, is_system, text, sent_at, data) VALUES (?, ?, ?, ?, ?, ?, ?)');
                foreach (array_values($msgs) as $i => $m) {
                    $ins->execute([$o['id'], $i, (!empty($m['me']) ? 'me' : (empty($m['sys']) ? 'other' : null)), empty($m['sys']) ? 0 : 1, str($m['text'] ?? null, 65000), dt($m['at'] ?? null), json_encode($m, JSON_UNESCAPED_UNICODE)]);
                }
            }
            $written++;
        }
    }
    foreach ($in['remove'] ?? [] as $key => $ids) {
        if (!isset($COLLECTIONS[$key]) || !is_array($ids) || !$ids) continue;
        $table = $COLLECTIONS[$key]['table'];
        $del = $pdo->prepare("DELETE FROM $table WHERE id = ?");
        foreach ($ids as $id) $del->execute([(string) $id]);
    }
    $set = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($in['settings'] ?? [] as $k => $v) $set->execute([str($k, 40), json_encode($v, JSON_UNESCAPED_UNICODE)]);
    $pdo->commit();
    reply(200, ['ok' => true, 'written' => $written]);
} catch (Throwable $e) {
    $pdo->rollBack();
    reply(500, ['ok' => false, 'error' => $e->getMessage()]);
}
