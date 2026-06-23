<?php
declare(strict_types=1);

function setup_admin_form(): void
{
    ensure_default_plans();
    if (admin_exists()) { flash('error', 'Já existe uma conta administradora.'); redirect('/login'); }
    render_header('Criar primeiro admin'); ?>
    <div class="panel" style="max-width:620px;margin:auto;">
        <h1>Criar primeiro administrador</h1>
        <p class="muted">Esta tela fica bloqueada automaticamente depois que o primeiro admin é criado.</p>
        <form method="post" action="<?= h(app_url('/setup-admin')) ?>">
            <?= csrf_field() ?>
            <div class="form-row"><label>Nome</label><input name="name" required maxlength="160"></div>
            <div class="form-row"><label>E-mail</label><input type="email" name="email" required maxlength="190"></div>
            <div class="form-row"><label>Senha</label><input type="password" name="password" required minlength="8"></div>
            <button type="submit">Criar admin</button>
        </form>
    </div><?php render_footer();
}
function setup_admin_submit(): void
{
    ensure_default_plans(); verify_csrf();
    if (admin_exists()) { flash('error','Já existe admin.'); redirect('/login'); }
    $name = trim((string)($_POST['name'] ?? '')); $email = strtolower(trim((string)($_POST['email'] ?? ''))); $password = (string)($_POST['password'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) { flash('error','Dados inválidos.'); redirect('/setup-admin'); }
    $stmt = db()->prepare("INSERT INTO users (name,email,password_hash,role,status,plan_id) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),'admin','active',default_plan_id()]);
    $_SESSION['user_id'] = (int)db()->lastInsertId(); audit_log('admin_created', (int)$_SESSION['user_id']); redirect('/admin');
}
function register_form(): void
{
    if (current_user()) redirect('/'); ensure_default_plans();
    render_header('Criar conta grátis'); ?>
    <div class="panel" style="max-width:560px;margin:auto;">
        <h1>Criar conta grátis</h1>
        <p class="muted">Todo cadastro público entra automaticamente no plano Free, com 10 assinaturas por mês.</p>
        <form method="post" action="<?= h(app_url('/register')) ?>">
            <?= csrf_field() ?>
            <div class="form-row"><label>Nome</label><input name="name" required maxlength="160" autocomplete="name"></div>
            <div class="form-row"><label>E-mail</label><input type="email" name="email" required maxlength="190" autocomplete="email"></div>
            <div class="form-row"><label>Senha</label><input type="password" name="password" required minlength="8" autocomplete="new-password"></div>
            <button type="submit">Criar conta Free</button>
        </form>
    </div><?php render_footer();
}
function register_submit(): void
{
    verify_csrf(); ensure_default_plans();
    $name=trim((string)($_POST['name']??'')); $email=strtolower(trim((string)($_POST['email']??''))); $password=(string)($_POST['password']??'');
    if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<8) { flash('error','Informe nome, e-mail válido e senha com pelo menos 8 caracteres.'); redirect('/register'); }
    try {
        $stmt=db()->prepare("INSERT INTO users (name,email,password_hash,role,status,plan_id) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),'customer','active',default_plan_id()]);
        $_SESSION['user_id']=(int)db()->lastInsertId(); audit_log('user_registered',(int)$_SESSION['user_id'],null,null,['plan'=>'free']); redirect('/');
    } catch (PDOException $e) { flash('error','Não foi possível criar a conta. Talvez o e-mail já exista.'); redirect('/register'); }
}
function login_form(): void
{
    if (current_user()) redirect('/'); render_header('Entrar'); ?>
    <div class="panel" style="max-width:520px;margin:auto;"><h1>Entrar</h1>
        <form method="post" action="<?= h(app_url('/login')) ?>"><?= csrf_field() ?>
            <div class="form-row"><label>E-mail</label><input type="email" name="email" required autocomplete="email"></div>
            <div class="form-row"><label>Senha</label><input type="password" name="password" required autocomplete="current-password"></div>
            <button type="submit">Entrar</button>
        </form>
    </div><?php render_footer();
}
function login_submit(): void
{
    verify_csrf();
    $email=strtolower(trim((string)($_POST['email']??''))); $password=(string)($_POST['password']??'');
    $stmt=db()->prepare('SELECT * FROM users WHERE email=? LIMIT 1'); $stmt->execute([$email]); $user=$stmt->fetch();
    if (!$user || !password_verify($password,$user['password_hash'])) { flash('error','Credenciais inválidas.'); redirect('/login'); }
    if ($user['status'] === 'suspended') { flash('error','Conta suspensa pelo administrador.'); redirect('/login'); }
    session_regenerate_id(true); $_SESSION['user_id']=(int)$user['id']; audit_log('user_login',(int)$user['id']); redirect('/');
}
function logout_submit(): void { verify_csrf(); $u=current_user(); if($u) audit_log('user_logout',(int)$u['id']); session_destroy(); redirect('/login'); }
