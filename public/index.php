<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

if ($basePath !== '' && $basePath !== '/' && str_starts_with($uriPath, $basePath)) {
    $uriPath = substr($uriPath, strlen($basePath)) ?: '/';
}

$path = '/' . trim($uriPath, '/');
$path = $path === '/' ? '/' : rtrim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    route($method, $path);
} catch (Throwable $e) {
    error_log($e->getMessage() . "\n" . $e->getTraceAsString());
    http_response_code(500);
    render_header('Erro interno');
    echo '<div class="panel"><h1>Erro interno</h1><p class="muted">Não foi possível processar a solicitação. Confira banco, .env e logs do PHP.</p></div>';
    render_footer();
}
