<?php
declare(strict_types=1);

function document_new_form(): void
{
    $user=require_auth(); assert_can_create_signature($user,1); $q=quota_summary($user);
    render_header('Novo contrato'); ?>
    <div class="panel" style="max-width:780px;margin:auto;">
        <h1>Novo contrato</h1>
        <p class="muted">Seu saldo mensal: <?= $q['unlimited'] ? 'ilimitado' : ((int)$q['remaining'].' assinatura(s) restante(s)') ?>. O arquivo PDF fica em storage privado e recebe hash SHA-256.</p>
        <form method="post" action="<?= h(app_url('/documents')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-row"><label>Título do contrato</label><input name="title" required maxlength="220" placeholder="Ex: Contrato de prestação de serviços"></div>
            <div class="grid grid-2"><div class="form-row"><label>Nome do signatário</label><input name="signer_name" required maxlength="160"></div><div class="form-row"><label>E-mail do signatário</label><input type="email" name="signer_email" required maxlength="190"></div></div>
            <div class="form-row"><label>CPF/CNPJ do signatário, opcional</label><input name="signer_document" maxlength="40"></div>
            <div class="form-row"><label>PDF do contrato</label><input type="file" name="contract_pdf" accept="application/pdf,.pdf" required></div>
            <button type="submit">Gerar convite</button>
        </form>
    </div><?php render_footer();
}
function document_create(): void
{
    $user=require_auth(); verify_csrf(); assert_can_create_signature($user,1);
    $title=trim((string)($_POST['title']??'')); $signerName=trim((string)($_POST['signer_name']??'')); $signerEmail=strtolower(trim((string)($_POST['signer_email']??''))); $signerDocument=trim((string)($_POST['signer_document']??''))?:null;
    if($title==='' || $signerName==='' || !filter_var($signerEmail,FILTER_VALIDATE_EMAIL)){ flash('error','Preencha título, nome e e-mail válido do signatário.'); redirect('/documents/new'); }
    if(empty($_FILES['contract_pdf']) || $_FILES['contract_pdf']['error']!==UPLOAD_ERR_OK){ flash('error','Falha no upload do PDF.'); redirect('/documents/new'); }
    $file=$_FILES['contract_pdf'];
    if((int)$file['size']<=0 || (int)$file['size']>20*1024*1024){ flash('error','O PDF precisa ter até 20 MB.'); redirect('/documents/new'); }
    $finfo=new finfo(FILEINFO_MIME_TYPE); $mime=$finfo->file($file['tmp_name']); $originalName=basename((string)$file['name']); $extension=strtolower(pathinfo($originalName,PATHINFO_EXTENSION));
    if($mime!=='application/pdf' || $extension!=='pdf'){ flash('error','Envie apenas arquivo PDF válido.'); redirect('/documents/new'); }
    $storedName=bin2hex(random_bytes(20)).'.pdf'; $relativePath='contracts/'.$storedName; $target=STORAGE_PATH.'/'.$relativePath;
    if(!move_uploaded_file($file['tmp_name'],$target)){ flash('error','Não foi possível gravar o arquivo no storage.'); redirect('/documents/new'); }
    chmod($target,0640); $sha256=hash_file('sha256',$target); $pdo=db(); $pdo->beginTransaction();
    try{
        $stmt=$pdo->prepare('INSERT INTO documents (creator_id,title,original_filename,file_path,mime_type,size_bytes,sha256,status) VALUES (?,?,?,?,?,?,?,"pending")');
        $stmt->execute([(int)$user['id'],$title,$originalName,$relativePath,$mime,(int)$file['size'],$sha256]); $documentId=(int)$pdo->lastInsertId();
        $token=random_token(32); $stmt=$pdo->prepare('INSERT INTO signers (document_id,name,email,document_number,token_hash,status) VALUES (?,?,?,?,?,"pending")');
        $stmt->execute([$documentId,$signerName,$signerEmail,$signerDocument,token_hash($token)]); $signerId=(int)$pdo->lastInsertId(); $pdo->commit();
        $link=app_url('/sign?token='.rawurlencode($token)); send_invite_email($signerEmail,$signerName,$title,$link);
        audit_log('document_created',(int)$user['id'],$documentId,$signerId,['title'=>$title,'sha256'=>$sha256,'plan'=>effective_plan_for_user($user)['slug']]);
        audit_log('signer_invited',(int)$user['id'],$documentId,$signerId,['email'=>$signerEmail]); $_SESSION['last_invite_'.$documentId]=$link;
        flash('success','Contrato criado e convite gerado.'); redirect('/documents/view?id='.$documentId);
    } catch(Throwable $e){ $pdo->rollBack(); @unlink($target); throw $e; }
}
function document_view(): void
{
    $user=require_auth(); $id=(int)($_GET['id']??0); $doc=document_for_admin_or_owner($id,$user);
    if(!$doc){ http_response_code(404); render_header('Contrato não encontrado'); echo '<div class="panel"><h1>Contrato não encontrado</h1></div>'; render_footer(); return; }
    $signers=signers_for_document((int)$doc['id']); $inviteLink=$_SESSION['last_invite_'.$doc['id']]??null; unset($_SESSION['last_invite_'.$doc['id']]);
    $auditStmt=db()->prepare('SELECT * FROM audit_logs WHERE document_id=? ORDER BY id ASC'); $auditStmt->execute([(int)$doc['id']]); $audits=$auditStmt->fetchAll();
    $filePath=STORAGE_PATH.'/'.$doc['file_path']; $currentHash=is_file($filePath)?hash_file('sha256',$filePath):'arquivo ausente'; $hashOk=hash_equals((string)$doc['sha256'],(string)$currentHash);
    render_header('Contrato'); ?>
    <div class="grid grid-2">
        <section class="panel"><h1><?= h($doc['title']) ?></h1><p class="muted"><?= h($doc['original_filename']) ?> · Cliente: <?= h($doc['owner_name']) ?></p>
            <p>Status: <span class="badge badge-<?= h($doc['status']) ?>"><?= h($doc['status']) ?></span></p><p>Integridade do arquivo: <strong><?= $hashOk?'OK':'FALHA' ?></strong></p>
            <div class="form-row"><label>Hash SHA-256 registrado</label><div class="codebox"><?= h($doc['sha256']) ?></div></div>
            <div class="form-row"><label>Hash SHA-256 atual</label><div class="codebox"><?= h($currentHash) ?></div></div>
            <a class="button" href="<?= h(app_url('/file?document_id='.(int)$doc['id'])) ?>" target="_blank">Baixar PDF</a>
            <?php if($doc['status']==='pending'): ?><form method="post" action="<?= h(app_url('/documents/cancel')) ?>" style="margin-top:12px" onsubmit="return confirm('Cancelar este contrato?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$doc['id'] ?>"><button class="button-danger" type="submit">Cancelar contrato</button></form><?php endif; ?>
        </section>
        <section class="panel"><h2>Signatários</h2>
            <?php if($inviteLink): ?><div class="alert alert-info"><strong>Link de assinatura gerado:</strong><div class="codebox" style="margin-top:10px"><?= h($inviteLink) ?></div><p class="small muted">Se o e-mail estiver desativado, veja também storage/mail/mail.log.</p></div><?php endif; ?>
            <?php foreach($signers as $s): ?><div class="card" style="margin-bottom:12px"><strong><?= h($s['name']) ?></strong><br><span class="muted small"><?= h($s['email']) ?></span><br><br><span class="badge badge-<?= h($s['status']) ?>"><?= h($s['status']) ?></span>
                <?php if($s['status']==='signed'): ?><p class="small">Assinado em UTC: <?= h($s['signed_at']) ?><br>IP: <?= h($s['signed_ip']) ?></p><?php if($s['signature_type']==='drawn' && $s['signature_data']): ?><img alt="Assinatura" src="<?= h($s['signature_data']) ?>" style="max-width:100%;background:#fff;border-radius:12px;padding:8px"><?php else: ?><div class="codebox"><?= h($s['signature_data']) ?></div><?php endif; ?><p><a class="button button-secondary" href="<?= h(app_url('/receipt?document_id='.(int)$doc['id'].'&signer_id='.(int)$s['id'])) ?>" target="_blank">Ver certificado</a></p><?php endif; ?>
            </div><?php endforeach; ?>
        </section>
    </div>
    <section class="panel" style="margin-top:18px"><h2>Trilha de auditoria</h2><div class="table-wrap"><table><thead><tr><th>Data UTC</th><th>Evento</th><th>IP</th><th>Hash encadeado</th></tr></thead><tbody><?php foreach($audits as $a): ?><tr><td><?= h($a['created_at']) ?></td><td><?= h($a['event']) ?></td><td><?= h($a['ip_address']) ?></td><td><span class="small codebox" style="display:block;padding:8px"><?= h($a['event_hash']) ?></span></td></tr><?php endforeach; ?></tbody></table></div></section>
    <?php render_footer();
}
function document_cancel(): void
{
    $user=require_auth(); verify_csrf(); $id=(int)($_POST['id']??0); $doc=document_for_admin_or_owner($id,$user);
    if(!$doc || $doc['status']!=='pending'){ flash('error','Contrato não encontrado ou não pode ser cancelado.'); redirect('/'); }
    db()->prepare('UPDATE documents SET status="cancelled" WHERE id=?')->execute([$id]); db()->prepare('UPDATE signers SET status="cancelled" WHERE document_id=? AND status="pending"')->execute([$id]);
    audit_log('document_cancelled',(int)$user['id'],$id,null,['title'=>$doc['title']]); flash('success','Contrato cancelado.'); redirect('/documents/view?id='.$id);
}
function file_download(): void
{
    $relativePath=null; $downloadName='contrato.pdf';
    if(!empty($_GET['document_id'])){ $user=require_auth(); $doc=document_for_admin_or_owner((int)$_GET['document_id'],$user); if(!$doc){ http_response_code(404); exit('Arquivo não encontrado.'); } $relativePath=$doc['file_path']; $downloadName=$doc['original_filename']; }
    elseif(!empty($_GET['token'])){ $signer=signer_by_token((string)$_GET['token']); if(!$signer || !in_array($signer['status'],['pending','signed'],true)){ http_response_code(404); exit('Arquivo não encontrado.'); } $relativePath=$signer['file_path']; $downloadName=$signer['original_filename']; }
    if(!$relativePath){ http_response_code(400); exit('Parâmetro inválido.'); }
    $file=STORAGE_PATH.'/'.$relativePath; if(!is_file($file)){ http_response_code(404); exit('Arquivo ausente no storage.'); }
    header('Content-Type: application/pdf'); header('Content-Length: '.filesize($file)); header('Content-Disposition: inline; filename="'.addslashes($downloadName).'"'); header('X-Content-Type-Options: nosniff'); readfile($file); exit;
}
