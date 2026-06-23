<?php
declare(strict_types=1);

function render_header(string $title): void
{
    $user = current_user();
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> · <?= h(app_name()) ?></title>
    <link rel="stylesheet" href="<?= h(app_url('/assets/style.css')) ?>">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= h(app_url('/')) ?>"><?= h(app_name()) ?></a>
    <nav>
        <?php if ($user): ?>
            <a href="<?= h(app_url('/')) ?>">Dashboard</a>
            <a href="<?= h(app_url('/documents/new')) ?>">Novo contrato</a>
            <?php if (is_admin($user)): ?>
                <a href="<?= h(app_url('/admin')) ?>">Admin</a>
                <a href="<?= h(app_url('/admin/users')) ?>">Clientes</a>
                <a href="<?= h(app_url('/admin/plans')) ?>">Planos</a>
                <a href="<?= h(app_url('/admin/modules')) ?>">Módulos</a>
            <?php endif; ?>
            <form method="post" action="<?= h(app_url('/logout')) ?>" class="inline-form"><?= csrf_field() ?><button class="link-button" type="submit">Sair</button></form>
        <?php else: ?>
            <a href="<?= h(app_url('/login')) ?>">Entrar</a>
            <a href="<?= h(app_url('/register')) ?>">Criar conta grátis</a>
        <?php endif; ?>
    </nav>
</header>
<main class="container">
<?php foreach (flashes() as $flash): ?><div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div><?php endforeach; ?>
    <?php
}
function render_footer(): void
{
    ?>
</main>
<footer class="footer"><span>SaaS de assinatura eletrônica com planos, módulos premium, quota mensal e auditoria.</span></footer>
</body>
</html>
<?php
}
