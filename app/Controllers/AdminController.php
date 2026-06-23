<?php
declare(strict_types=1);

function admin_dashboard(): void
{
    require_admin();
    $pdo=db();
    $stats=[
        'users'=>(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'active'=>(int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn(),
        'documents'=>(int)$pdo->query('SELECT COUNT(*) FROM documents')->fetchColumn(),
        'signed'=>(int)$pdo->query("SELECT COUNT(*) FROM signers WHERE status='signed'")->fetchColumn(),
    ];
    $stmt=$pdo->query('SELECT u.id,u.name,u.email,u.role,u.status,u.barter_enabled,u.created_at,p.name plan_name FROM users u LEFT JOIN plans p ON p.id=u.plan_id ORDER BY u.created_at DESC LIMIT 10');
    $users=$stmt->fetchAll();
    render_header('Admin'); ?>
    <section class="panel"><h1>Painel administrativo</h1><p class="muted">Você pode alterar qualquer propriedade dos clientes, liberar plano premium, registrar módulos e documentar permutas.</p></section>
    <section class="grid grid-4" style="margin:18px 0;">
        <div class="kpi"><span class="muted">Clientes</span><strong><?= $stats['users'] ?></strong></div>
        <div class="kpi"><span class="muted">Ativos</span><strong><?= $stats['active'] ?></strong></div>
        <div class="kpi"><span class="muted">Contratos</span><strong><?= $stats['documents'] ?></strong></div>
        <div class="kpi"><span class="muted">Assinados</span><strong><?= $stats['signed'] ?></strong></div>
    </section>
    <section class="panel"><h2>Últimos clientes</h2><div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Plano</th><th>Perfil</th><th>Status</th><th>Permuta</th><th>Ação</th></tr></thead><tbody>
    <?php foreach($users as $u): ?><tr>
        <td><?= h($u['name']) ?><br><span class="muted small"><?= h($u['email']) ?></span></td>
        <td><?= h($u['plan_name'] ?: 'sem plano') ?></td>
        <td><span class="badge badge-<?= h($u['role']) ?>"><?= h($u['role']) ?></span></td>
        <td><span class="badge badge-<?= h($u['status']) ?>"><?= h($u['status']) ?></span></td>
        <td><?= (int)$u['barter_enabled']===1 ? 'Sim' : 'Não' ?></td>
        <td><a class="button button-secondary" href="<?= h(app_url('/admin/users/edit?id='.(int)$u['id'])) ?>">Editar</a></td>
    </tr><?php endforeach; ?></tbody></table></div></section>
    <?php render_footer();
}
function admin_users(): void
{
    require_admin();
    $q=trim((string)($_GET['q']??''));
    if($q!==''){
        $stmt=db()->prepare('SELECT u.*,p.name plan_name FROM users u LEFT JOIN plans p ON p.id=u.plan_id WHERE u.name LIKE ? OR u.email LIKE ? ORDER BY u.created_at DESC LIMIT 200');
        $stmt->execute(['%'.$q.'%','%'.$q.'%']);
    } else {
        $stmt=db()->query('SELECT u.*,p.name plan_name FROM users u LEFT JOIN plans p ON p.id=u.plan_id ORDER BY u.created_at DESC LIMIT 200');
    }
    $users=$stmt->fetchAll();
    render_header('Clientes'); ?>
    <section class="panel"><h1>Clientes</h1>
        <form method="get" action="<?= h(app_url('/admin/users')) ?>" class="grid grid-2"><input name="q" value="<?= h($q) ?>" placeholder="Buscar por nome ou e-mail"><button type="submit">Buscar</button></form>
    </section><br>
    <section class="panel"><div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Plano</th><th>Limite efetivo</th><th>Uso mês</th><th>Role/status</th><th>Permuta</th><th>Ação</th></tr></thead><tbody>
    <?php foreach($users as $u): $qq=quota_summary($u); ?><tr>
        <td><?= h($u['name']) ?><br><span class="muted small"><?= h($u['email']) ?></span></td>
        <td><?= h($u['plan_name'] ?: 'sem plano') ?></td>
        <td><?= $qq['unlimited'] ? 'Ilimitado' : (int)$qq['limit'] ?></td>
        <td><?= (int)$qq['used'] ?></td>
        <td><span class="badge badge-<?= h($u['role']) ?>"><?= h($u['role']) ?></span> <span class="badge badge-<?= h($u['status']) ?>"><?= h($u['status']) ?></span></td>
        <td><?= (int)$u['barter_enabled']===1 ? 'Sim' : 'Não' ?></td>
        <td><a class="button button-secondary" href="<?= h(app_url('/admin/users/edit?id='.(int)$u['id'])) ?>">Editar tudo</a></td>
    </tr><?php endforeach; ?></tbody></table></div></section><?php render_footer();
}
function admin_user_edit(): void
{
    require_admin();
    $id=(int)($_GET['id']??0);
    $stmt=db()->prepare('SELECT u.*,p.name plan_name FROM users u LEFT JOIN plans p ON p.id=u.plan_id WHERE u.id=? LIMIT 1'); $stmt->execute([$id]); $u=$stmt->fetch();
    if(!$u){ http_response_code(404); exit('Cliente não encontrado.'); }
    $plans=all_active_plans(); $modules=all_modules(); $selected=user_module_ids($id); $quota=quota_summary($u);
    render_header('Editar cliente'); ?>
    <section class="panel"><h1>Editar cliente</h1><p class="muted">Autoridade administrativa total: plano, limite, status, papel, permuta, anotações e módulos.</p>
        <form method="post" action="<?= h(app_url('/admin/users/update')) ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <div class="grid grid-2">
                <div class="form-row"><label>Nome</label><input name="name" value="<?= h($u['name']) ?>" required maxlength="160"></div>
                <div class="form-row"><label>E-mail</label><input type="email" name="email" value="<?= h($u['email']) ?>" required maxlength="190"></div>
                <div class="form-row"><label>Perfil</label><select name="role"><option value="customer" <?= $u['role']==='customer'?'selected':'' ?>>Cliente</option><option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>Admin</option></select></div>
                <div class="form-row"><label>Status</label><select name="status"><option value="active" <?= $u['status']==='active'?'selected':'' ?>>Ativo</option><option value="suspended" <?= $u['status']==='suspended'?'selected':'' ?>>Suspenso</option></select></div>
                <div class="form-row"><label>Plano</label><select name="plan_id"><?php foreach($plans as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$u['plan_id']===(int)$p['id']?'selected':'' ?>><?= h($p['name']) ?> · <?= (int)$p['monthly_signature_limit']<0?'Ilimitado':(int)$p['monthly_signature_limit'].'/mês' ?> · <?= money_br((int)$p['price_cents']) ?></option><?php endforeach; ?></select></div>
                <div class="form-row"><label>Limite override</label><input name="monthly_signature_limit_override" value="<?= h($u['monthly_signature_limit_override']) ?>" placeholder="vazio = usa plano; -1 = ilimitado"></div>
                <div class="form-row"><label>Premium até</label><input type="date" name="premium_until" value="<?= h($u['premium_until']) ?>"><span class="small muted">Vazio = sem vencimento automático. Se vencer, volta ao Free efetivo.</span></div>
                <div class="form-row"><label>Uso atual</label><input disabled value="<?= $quota['unlimited'] ? 'Ilimitado' : (int)$quota['used'].' de '.(int)$quota['limit'] ?>"></div>
            </div>
            <div class="form-row"><label><input type="checkbox" name="barter_enabled" value="1" style="width:auto" <?= (int)$u['barter_enabled']===1?'checked':'' ?>> Liberado por permuta/acordo manual</label></div>
            <div class="form-row"><label>Notas da permuta</label><textarea name="barter_notes" placeholder="Ex: liberado Premium 100 em troca de divulgação, serviço, hospedagem, etc."><?= h($u['barter_notes']) ?></textarea></div>
            <div class="form-row"><label>Notas internas do admin</label><textarea name="admin_notes"><?= h($u['admin_notes']) ?></textarea></div>
            <h2>Módulos premium</h2><div class="checkbox-list">
                <?php foreach($modules as $m): ?><label class="checkbox-row"><input type="checkbox" name="modules[]" value="<?= (int)$m['id'] ?>" <?= in_array((int)$m['id'],$selected,true)?'checked':'' ?>><span><strong><?= h($m['name']) ?></strong><br><span class="muted small"><?= h($m['description']) ?> · <?= money_br((int)$m['monthly_price_cents']) ?> · <?= (int)$m['is_active']===1?'ativo':'inativo' ?></span></span></label><?php endforeach; ?>
            </div><br><button type="submit">Salvar alterações do cliente</button>
        </form>
    </section><?php render_footer();
}
function admin_user_update(): void
{
    $admin=require_admin(); verify_csrf();
    $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??'')); $email=strtolower(trim((string)($_POST['email']??'')));
    $role=in_array($_POST['role']??'', ['customer','admin'], true) ? (string)$_POST['role'] : 'customer';
    $status=in_array($_POST['status']??'', ['active','suspended'], true) ? (string)$_POST['status'] : 'active';
    $planId=(int)($_POST['plan_id']??default_plan_id());
    $overrideRaw=trim((string)($_POST['monthly_signature_limit_override']??'')); $override=$overrideRaw===''?null:(int)$overrideRaw;
    $premiumUntil=trim((string)($_POST['premium_until']??'')); $premiumUntil=$premiumUntil===''?null:$premiumUntil;
    $barter=isset($_POST['barter_enabled'])?1:0; $barterNotes=trim((string)($_POST['barter_notes']??'')); $adminNotes=trim((string)($_POST['admin_notes']??''));
    if($id<=0 || $name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL)){ flash('error','Dados inválidos.'); redirect('/admin/users'); }
    $pdo=db(); $pdo->beginTransaction();
    try{
        $stmt=$pdo->prepare('UPDATE users SET name=?, email=?, role=?, status=?, plan_id=?, monthly_signature_limit_override=?, premium_until=?, barter_enabled=?, barter_notes=?, admin_notes=? WHERE id=?');
        $stmt->execute([$name,$email,$role,$status,$planId,$override,$premiumUntil,$barter,$barterNotes,$adminNotes,$id]);
        $pdo->prepare('DELETE FROM user_modules WHERE user_id=?')->execute([$id]);
        $moduleIds=array_map('intval', $_POST['modules']??[]);
        if($moduleIds){ $ins=$pdo->prepare('INSERT INTO user_modules (user_id,module_id,granted_by,notes) VALUES (?,?,?,?)'); foreach(array_unique($moduleIds) as $mid) $ins->execute([$id,$mid,(int)$admin['id'],$barter?'Liberado manualmente pelo admin, possível permuta.':'Liberado manualmente pelo admin.']); }
        $pdo->commit(); audit_log('admin_user_updated',(int)$admin['id'],null,null,['target_user_id'=>$id,'plan_id'=>$planId,'override'=>$override,'barter'=>$barter,'modules'=>$moduleIds]);
        flash('success','Cliente atualizado.'); redirect('/admin/users/edit?id='.$id);
    } catch(Throwable $e){ $pdo->rollBack(); flash('error','Erro ao atualizar cliente. E-mail pode estar duplicado.'); redirect('/admin/users/edit?id='.$id); }
}
function admin_plans(): void
{
    require_admin(); ensure_default_plans(); $plans=db()->query('SELECT * FROM plans ORDER BY price_cents ASC,id ASC')->fetchAll();
    render_header('Planos'); ?>
    <section class="panel"><h1>Planos SaaS</h1><p class="muted">Use limite -1 para ilimitado. Contas públicas entram no slug <strong>free</strong>.</p>
    <form method="post" action="<?= h(app_url('/admin/plans/save')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="0">
        <div class="grid grid-2"><div class="form-row"><label>Nome</label><input name="name" required></div><div class="form-row"><label>Slug</label><input name="slug" required placeholder="premium-100"></div><div class="form-row"><label>Limite mensal</label><input name="monthly_signature_limit" type="number" value="10"></div><div class="form-row"><label>Preço em centavos</label><input name="price_cents" type="number" value="0"></div></div>
        <div class="form-row"><label>Descrição</label><textarea name="description"></textarea></div><button type="submit">Criar plano</button>
    </form></section><br>
    <section class="panel"><h2>Planos cadastrados</h2><div class="table-wrap"><table><thead><tr><th>Plano</th><th>Slug</th><th>Limite</th><th>Preço</th><th>Ativo</th><th>Salvar</th></tr></thead><tbody>
    <?php foreach($plans as $p): ?><tr><form method="post" action="<?= h(app_url('/admin/plans/save')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <td><input name="name" value="<?= h($p['name']) ?>"></td><td><input name="slug" value="<?= h($p['slug']) ?>"></td><td><input type="number" name="monthly_signature_limit" value="<?= (int)$p['monthly_signature_limit'] ?>"></td><td><input type="number" name="price_cents" value="<?= (int)$p['price_cents'] ?>"></td><td><select name="is_active"><option value="1" <?= (int)$p['is_active']===1?'selected':'' ?>>Sim</option><option value="0" <?= (int)$p['is_active']===0?'selected':'' ?>>Não</option></select><textarea name="description" style="margin-top:8px"><?= h($p['description']) ?></textarea></td><td><button type="submit">Salvar</button></td>
    </form></tr><?php endforeach; ?></tbody></table></div></section><?php render_footer();
}
function admin_plan_save(): void
{
    $admin=require_admin(); verify_csrf(); $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??'')); $slug=strtolower(trim((string)($_POST['slug']??'')));
    $limit=(int)($_POST['monthly_signature_limit']??10); $price=(int)($_POST['price_cents']??0); $desc=trim((string)($_POST['description']??'')); $active=(int)($_POST['is_active']??1);
    if($name===''||$slug===''){ flash('error','Nome e slug são obrigatórios.'); redirect('/admin/plans'); }
    try{ if($id>0){ $stmt=db()->prepare('UPDATE plans SET name=?,slug=?,monthly_signature_limit=?,price_cents=?,description=?,is_active=? WHERE id=?'); $stmt->execute([$name,$slug,$limit,$price,$desc,$active,$id]); }
        else { $stmt=db()->prepare('INSERT INTO plans (name,slug,monthly_signature_limit,price_cents,description,is_active) VALUES (?,?,?,?,?,1)'); $stmt->execute([$name,$slug,$limit,$price,$desc]); }
        audit_log('admin_plan_saved',(int)$admin['id'],null,null,['plan_id'=>$id,'slug'=>$slug]); flash('success','Plano salvo.'); } catch(Throwable $e){ flash('error','Não foi possível salvar o plano. Slug pode estar duplicado.'); }
    redirect('/admin/plans');
}
function admin_modules(): void
{
    require_admin(); $mods=all_modules(); render_header('Módulos'); ?>
    <section class="panel"><h1>Módulos premium</h1><p class="muted">Cadastre recursos extras para liberar por cliente, inclusive por permuta.</p>
    <form method="post" action="<?= h(app_url('/admin/modules/save')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="0">
        <div class="grid grid-2"><div class="form-row"><label>Nome</label><input name="name" required></div><div class="form-row"><label>Slug</label><input name="slug" required placeholder="api-assinatura"></div><div class="form-row"><label>Preço mensal em centavos</label><input type="number" name="monthly_price_cents" value="0"></div></div>
        <div class="form-row"><label>Descrição</label><textarea name="description"></textarea></div><button type="submit">Criar módulo</button>
    </form></section><br>
    <section class="panel"><h2>Módulos cadastrados</h2><div class="table-wrap"><table><thead><tr><th>Nome</th><th>Slug</th><th>Preço</th><th>Ativo/descrição</th><th>Salvar</th></tr></thead><tbody>
    <?php foreach($mods as $m): ?><tr><form method="post" action="<?= h(app_url('/admin/modules/save')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <td><input name="name" value="<?= h($m['name']) ?>"></td><td><input name="slug" value="<?= h($m['slug']) ?>"></td><td><input type="number" name="monthly_price_cents" value="<?= (int)$m['monthly_price_cents'] ?>"></td><td><select name="is_active"><option value="1" <?= (int)$m['is_active']===1?'selected':'' ?>>Sim</option><option value="0" <?= (int)$m['is_active']===0?'selected':'' ?>>Não</option></select><textarea name="description" style="margin-top:8px"><?= h($m['description']) ?></textarea></td><td><button type="submit">Salvar</button></td>
    </form></tr><?php endforeach; ?></tbody></table></div></section><?php render_footer();
}
function admin_module_save(): void
{
    $admin=require_admin(); verify_csrf(); $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??'')); $slug=strtolower(trim((string)($_POST['slug']??''))); $price=(int)($_POST['monthly_price_cents']??0); $desc=trim((string)($_POST['description']??'')); $active=(int)($_POST['is_active']??1);
    if($name===''||$slug===''){ flash('error','Nome e slug são obrigatórios.'); redirect('/admin/modules'); }
    try{ if($id>0){ $stmt=db()->prepare('UPDATE modules SET name=?,slug=?,description=?,monthly_price_cents=?,is_active=? WHERE id=?'); $stmt->execute([$name,$slug,$desc,$price,$active,$id]); }
        else { $stmt=db()->prepare('INSERT INTO modules (name,slug,description,monthly_price_cents,is_active) VALUES (?,?,?,?,1)'); $stmt->execute([$name,$slug,$desc,$price]); }
        audit_log('admin_module_saved',(int)$admin['id'],null,null,['module_id'=>$id,'slug'=>$slug]); flash('success','Módulo salvo.'); } catch(Throwable $e){ flash('error','Não foi possível salvar o módulo. Slug pode estar duplicado.'); }
    redirect('/admin/modules');
}
