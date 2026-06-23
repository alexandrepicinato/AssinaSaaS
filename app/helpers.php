<?php
declare(strict_types=1);

function app_name(): string { return env_value('APP_NAME', 'AssinaSaaS') ?? 'AssinaSaaS'; }
function current_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\');
    return $scheme . '://' . $host . ($script === '' ? '' : $script);
}
function app_url(string $path = ''): string
{
    $base = rtrim(env_value('APP_URL', '') ?: current_base_url(), '/');
    return $base . '/' . ltrim($path, '/');
}
function h(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money_br(int $cents): string { return 'R$ ' . number_format($cents / 100, 2, ',', '.'); }
function redirect(string $path): never { header('Location: ' . app_url($path)); exit; }

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">'; }
function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        exit('CSRF inválido. Atualize a página e tente novamente.');
    }
}
function flash(string $type, string $message): void { $_SESSION['flash'][] = ['type' => $type, 'message' => $message]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) return null;
    static $user = null;
    if ($user !== null) return $user;
    $stmt = db()->prepare('SELECT u.*, p.name AS plan_name, p.slug AS plan_slug, p.monthly_signature_limit AS plan_monthly_signature_limit, p.price_cents AS plan_price_cents FROM users u LEFT JOIN plans p ON p.id = u.plan_id WHERE u.id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;
    return $user;
}
function require_auth(): array { $u = current_user(); if (!$u) redirect('/login'); return $u; }
function is_admin(?array $u = null): bool { $u = $u ?: current_user(); return $u && ($u['role'] ?? '') === 'admin'; }
function require_admin(): array { $u = require_auth(); if (!is_admin($u)) { http_response_code(403); exit('Acesso negado.'); } return $u; }

function request_ip(): string
{
    foreach ([
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
        $_SERVER['HTTP_X_REAL_IP'] ?? null,
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ] as $candidate) {
        if (!$candidate) continue;
        $ip = trim(explode(',', $candidate)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    return '0.0.0.0';
}
function user_agent(): string { return substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 500); }
function random_token(int $bytes = 32): string { return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '='); }
function token_hash(string $token): string { return hash('sha256', $token); }

function admin_exists(): bool
{
    try {
        $stmt = db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}
function ensure_default_plans(): void
{
    $pdo = db();
    $pdo->exec("INSERT IGNORE INTO plans (name, slug, monthly_signature_limit, price_cents, description, is_active)
        VALUES ('Free', 'free', 10, 0, 'Plano gratuito com 10 assinaturas por mês.', 1)");
}
function default_plan_id(): int
{
    ensure_default_plans();
    $stmt = db()->prepare("SELECT id FROM plans WHERE slug = 'free' LIMIT 1");
    $stmt->execute();
    return (int)$stmt->fetchColumn();
}
function all_active_plans(): array
{
    ensure_default_plans();
    return db()->query('SELECT * FROM plans WHERE is_active = 1 ORDER BY price_cents ASC, id ASC')->fetchAll();
}
function all_modules(): array
{
    return db()->query('SELECT * FROM modules ORDER BY name ASC')->fetchAll();
}
function active_user_modules(int $userId): array
{
    $stmt = db()->prepare('SELECT m.*, um.expires_at, um.notes FROM user_modules um INNER JOIN modules m ON m.id = um.module_id WHERE um.user_id = ? AND m.is_active = 1 AND (um.expires_at IS NULL OR um.expires_at >= CURDATE()) ORDER BY m.name ASC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}
function user_module_ids(int $userId): array
{
    $stmt = db()->prepare('SELECT module_id FROM user_modules WHERE user_id = ?');
    $stmt->execute([$userId]);
    return array_map('intval', array_column($stmt->fetchAll(), 'module_id'));
}

function effective_plan_for_user(array $user): array
{
    ensure_default_plans();
    if (($user['role'] ?? '') === 'admin') {
        return ['name' => 'Admin', 'slug' => 'admin', 'monthly_signature_limit' => -1, 'price_cents' => 0, 'description' => 'Conta administrativa sem limite operacional.'];
    }
    $plan = [
        'name' => $user['plan_name'] ?: 'Free',
        'slug' => $user['plan_slug'] ?: 'free',
        'monthly_signature_limit' => $user['plan_monthly_signature_limit'] !== null ? (int)$user['plan_monthly_signature_limit'] : 10,
        'price_cents' => $user['plan_price_cents'] !== null ? (int)$user['plan_price_cents'] : 0,
    ];
    if (!empty($user['premium_until']) && $plan['slug'] !== 'free') {
        $today = new DateTimeImmutable('today');
        $expires = new DateTimeImmutable((string)$user['premium_until']);
        if ($expires < $today) {
            $freeStmt = db()->prepare("SELECT name, slug, monthly_signature_limit, price_cents, description FROM plans WHERE slug = 'free' LIMIT 1");
            $freeStmt->execute();
            $free = $freeStmt->fetch();
            if ($free) return $free;
        }
    }
    return $plan;
}
function effective_monthly_limit(array $user): int
{
    if (($user['role'] ?? '') === 'admin') return -1;
    if ($user['monthly_signature_limit_override'] !== null && $user['monthly_signature_limit_override'] !== '') return (int)$user['monthly_signature_limit_override'];
    $plan = effective_plan_for_user($user);
    return (int)$plan['monthly_signature_limit'];
}
function signature_usage_this_month(int $userId): int
{
    $first = gmdate('Y-m-01 00:00:00');
    $next = gmdate('Y-m-01 00:00:00', strtotime('+1 month'));
    $stmt = db()->prepare('SELECT COUNT(*) FROM signers s INNER JOIN documents d ON d.id = s.document_id WHERE d.creator_id = ? AND s.created_at >= ? AND s.created_at < ?');
    $stmt->execute([$userId, $first, $next]);
    return (int)$stmt->fetchColumn();
}
function quota_summary(array $user): array
{
    $limit = effective_monthly_limit($user);
    $used = signature_usage_this_month((int)$user['id']);
    return ['limit'=>$limit, 'used'=>$used, 'remaining'=>$limit < 0 ? -1 : max(0, $limit - $used), 'unlimited'=>$limit < 0];
}
function assert_can_create_signature(array $user, int $quantity = 1): void
{
    if (($user['status'] ?? '') !== 'active') { flash('error', 'Sua conta está suspensa. Fale com o administrador.'); redirect('/'); }
    $q = quota_summary($user);
    if (!$q['unlimited'] && $q['remaining'] < $quantity) { flash('error', 'Limite mensal atingido. Seu plano atual não permite gerar novas assinaturas neste mês.'); redirect('/'); }
}

function audit_log(string $event, ?int $userId = null, ?int $documentId = null, ?int $signerId = null, array $payload = []): void
{
    $pdo = db();
    $prev = $pdo->query('SELECT event_hash FROM audit_logs ORDER BY id DESC LIMIT 1')->fetchColumn() ?: '';
    $createdAt = gmdate('Y-m-d H:i:s');
    $base = ['event'=>$event,'user_id'=>$userId,'document_id'=>$documentId,'signer_id'=>$signerId,'ip'=>request_ip(),'user_agent'=>user_agent(),'created_at_utc'=>$createdAt,'payload'=>$payload];
    $json = json_encode($base, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $hash = hash('sha256', $prev . '|' . $json);
    $stmt = $pdo->prepare('INSERT INTO audit_logs (event, user_id, document_id, signer_id, ip_address, user_agent, payload_json, previous_hash, event_hash, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$event, $userId, $documentId, $signerId, request_ip(), user_agent(), $json, $prev, $hash, $createdAt]);
}
function send_invite_email(string $to, string $name, string $documentTitle, string $link): void
{
    $subject = 'Convite para assinar: ' . $documentTitle;
    $body = "Olá {$name},\n\nVocê recebeu um contrato para assinatura eletrônica.\n\nDocumento: {$documentTitle}\nLink seguro: {$link}\n\nSe não reconhece este convite, ignore esta mensagem.\n";
    $from = env_value('MAIL_FROM', 'noreply@localhost');
    if (env_value('MAIL_ENABLED', 'false') === 'true') @mail($to, $subject, $body, 'From: ' . $from);
    else file_put_contents(STORAGE_PATH . '/mail/mail.log', '[' . date('Y-m-d H:i:s') . "] TO={$to} SUBJECT={$subject}\n{$body}\n---\n", FILE_APPEND | LOCK_EX);
}
