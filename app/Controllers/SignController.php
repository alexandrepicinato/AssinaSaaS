<?php
declare(strict_types=1);

function sign_form(): void
{
    $token=(string)($_GET['token']??''); $signer=$token?signer_by_token($token):null;
    if(!$signer){ http_response_code(404); render_header('Convite inválido'); echo '<div class="panel"><h1>Convite inválido</h1><p class="muted">O link de assinatura não existe ou expirou.</p></div>'; render_footer(); return; }
    render_header('Assinar contrato');
    if($signer['status']==='signed'){ ?><div class="panel"><h1>Contrato já assinado</h1><p class="muted">Este convite já foi utilizado.</p><a class="button" href="<?= h(app_url('/receipt?token='.rawurlencode($token))) ?>">Ver certificado</a></div><?php render_footer(); return; }
    if($signer['status']==='cancelled' || $signer['document_status']==='cancelled'){ echo '<div class="panel"><h1>Contrato cancelado</h1><p class="muted">Este documento foi cancelado pelo responsável.</p></div>'; render_footer(); return; }
    ?>
    <div class="grid grid-2">
        <section class="panel"><h1><?= h($signer['title']) ?></h1><p class="muted">Responsável: <?= h($signer['owner_name']) ?> · <?= h($signer['owner_email']) ?></p><iframe class="pdf-frame" src="<?= h(app_url('/file?token='.rawurlencode($token))) ?>"></iframe><div class="form-row" style="margin-top:16px"><label>Hash SHA-256 do PDF</label><div class="codebox"><?= h($signer['sha256']) ?></div></div></section>
        <section class="panel"><h2>Confirmar assinatura</h2><p class="muted">Serão registrados nome, documento, IP, navegador, data/hora UTC, aceite e hash do PDF.</p>
            <form method="post" action="<?= h(app_url('/sign?token='.rawurlencode($token))) ?>" id="sign-form"><?= csrf_field() ?><input type="hidden" name="token" value="<?= h($token) ?>"><input type="hidden" name="signature_data" id="signature_data">
                <div class="form-row"><label>Nome completo</label><input name="signed_name" required maxlength="160" value="<?= h($signer['name']) ?>"></div>
                <div class="form-row"><label>CPF/CNPJ</label><input name="signed_document_number" maxlength="40" value="<?= h($signer['document_number']) ?>"></div>
                <div class="form-row"><label>Tipo de assinatura</label><select name="signature_type" id="signature_type"><option value="drawn">Assinatura desenhada</option><option value="typed">Assinatura digitada</option></select></div>
                <div id="drawn-box" class="form-row"><label>Desenhe sua assinatura</label><canvas id="signature-pad" class="signature-pad"></canvas><button type="button" class="button-secondary" id="clear-signature">Limpar assinatura</button></div>
                <div id="typed-box" class="form-row" style="display:none"><label>Assinatura digitada</label><input name="typed_signature" id="typed_signature" maxlength="160" placeholder="Digite seu nome como assinatura"></div>
                <div class="form-row"><label><input type="checkbox" name="accept_terms" value="1" required style="width:auto"> Li o documento, concordo com o conteúdo e declaro que desejo assiná-lo eletronicamente.</label></div><button type="submit">Assinar contrato</button>
            </form>
        </section>
    </div>
    <script>
    const canvas=document.getElementById('signature-pad'),ctx=canvas.getContext('2d');let drawing=false,hasInk=false;function resizeCanvas(){const ratio=Math.max(window.devicePixelRatio||1,1),rect=canvas.getBoundingClientRect(),data=canvas.toDataURL();canvas.width=rect.width*ratio;canvas.height=rect.height*ratio;ctx.scale(ratio,ratio);ctx.lineWidth=2;ctx.lineCap='round';ctx.strokeStyle='#111';if(hasInk){const img=new Image();img.onload=()=>ctx.drawImage(img,0,0,rect.width,rect.height);img.src=data}}function pos(e){const r=canvas.getBoundingClientRect(),t=e.touches?e.touches[0]:e;return{x:t.clientX-r.left,y:t.clientY-r.top}}function start(e){drawing=true;const p=pos(e);ctx.beginPath();ctx.moveTo(p.x,p.y);e.preventDefault()}function move(e){if(!drawing)return;const p=pos(e);ctx.lineTo(p.x,p.y);ctx.stroke();hasInk=true;e.preventDefault()}function end(){drawing=false}window.addEventListener('resize',resizeCanvas);resizeCanvas();canvas.addEventListener('mousedown',start);canvas.addEventListener('mousemove',move);window.addEventListener('mouseup',end);canvas.addEventListener('touchstart',start,{passive:false});canvas.addEventListener('touchmove',move,{passive:false});canvas.addEventListener('touchend',end);document.getElementById('clear-signature').addEventListener('click',()=>{ctx.clearRect(0,0,canvas.width,canvas.height);hasInk=false});document.getElementById('signature_type').addEventListener('change',e=>{document.getElementById('drawn-box').style.display=e.target.value==='drawn'?'block':'none';document.getElementById('typed-box').style.display=e.target.value==='typed'?'block':'none'});document.getElementById('sign-form').addEventListener('submit',e=>{const type=document.getElementById('signature_type').value;if(type==='drawn'){if(!hasInk){e.preventDefault();alert('Desenhe sua assinatura.');return}document.getElementById('signature_data').value=canvas.toDataURL('image/png')}else{const typed=document.getElementById('typed_signature').value.trim();if(typed.length<3){e.preventDefault();alert('Digite sua assinatura.');return}document.getElementById('signature_data').value=typed}});
    </script>
    <?php render_footer();
}
function sign_submit(): void
{
    verify_csrf(); $token=(string)($_POST['token']??$_GET['token']??''); $signer=$token?signer_by_token($token):null;
    if(!$signer || $signer['status']!=='pending' || $signer['document_status']!=='pending'){ flash('error','Convite inválido, já utilizado ou cancelado.'); redirect('/sign?token='.rawurlencode($token)); }
    $signedName=trim((string)($_POST['signed_name']??'')); $signedDocument=trim((string)($_POST['signed_document_number']??''))?:null; $signatureType=(string)($_POST['signature_type']??'drawn'); $signatureData=(string)($_POST['signature_data']??''); $accepted=(string)($_POST['accept_terms']??'')==='1';
    if($signedName==='' || !$accepted || !in_array($signatureType,['drawn','typed'],true)){ flash('error','Confirme nome, aceite e tipo de assinatura.'); redirect('/sign?token='.rawurlencode($token)); }
    if($signatureType==='drawn'){ if(!str_starts_with($signatureData,'data:image/png;base64,') || strlen($signatureData)>2000000){ flash('error','Assinatura desenhada inválida.'); redirect('/sign?token='.rawurlencode($token)); } }
    else { $signatureData=trim($signatureData); if(strlen($signatureData)<3 || strlen($signatureData)>160){ flash('error','Assinatura digitada inválida.'); redirect('/sign?token='.rawurlencode($token)); } }
    $file=STORAGE_PATH.'/'.$signer['file_path']; if(!is_file($file)){ flash('error','Arquivo do contrato não encontrado.'); redirect('/sign?token='.rawurlencode($token)); }
    $currentHash=hash_file('sha256',$file); if(!hash_equals((string)$signer['sha256'],(string)$currentHash)){ flash('error','O hash atual do PDF não confere com o hash registrado. Assinatura bloqueada.'); redirect('/sign?token='.rawurlencode($token)); }
    $pdo=db(); $pdo->beginTransaction();
    try{
        $stmt=$pdo->prepare('UPDATE signers SET status="signed", signed_name=?, signed_document_number=?, signature_type=?, signature_data=?, document_hash_at_sign=?, signed_ip=?, signed_user_agent=?, signed_at=UTC_TIMESTAMP() WHERE id=? AND status="pending"');
        $stmt->execute([$signedName,$signedDocument,$signatureType,$signatureData,$currentHash,request_ip(),user_agent(),(int)$signer['id']]);
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM signers WHERE document_id=? AND status<>"signed"'); $stmt->execute([(int)$signer['document_id']]);
        if((int)$stmt->fetchColumn()===0) $pdo->prepare('UPDATE documents SET status="signed" WHERE id=?')->execute([(int)$signer['document_id']]);
        $pdo->commit(); audit_log('document_signed',null,(int)$signer['document_id'],(int)$signer['id'],['signed_name'=>$signedName,'signed_document_number'=>$signedDocument,'signature_type'=>$signatureType,'document_hash_at_sign'=>$currentHash,'accepted_terms'=>true]); flash('success','Contrato assinado com sucesso.'); redirect('/receipt?token='.rawurlencode($token));
    } catch(Throwable $e){ $pdo->rollBack(); throw $e; }
}
function receipt_view(): void
{
    $signer=null;
    if(!empty($_GET['token'])){ $token=(string)$_GET['token']; $signer=signer_by_token($token); if(!$signer || $signer['status']!=='signed'){ http_response_code(404); exit('Certificado não encontrado.'); } }
    elseif(!empty($_GET['document_id']) && !empty($_GET['signer_id'])){ $user=require_auth(); $doc=document_for_admin_or_owner((int)$_GET['document_id'],$user); if(!$doc){ http_response_code(404); exit('Contrato não encontrado.'); } $stmt=db()->prepare('SELECT s.*, d.title, d.file_path, d.original_filename, d.sha256, d.status AS document_status, d.created_at AS document_created_at, u.name AS owner_name, u.email AS owner_email FROM signers s INNER JOIN documents d ON d.id=s.document_id INNER JOIN users u ON u.id=d.creator_id WHERE s.id=? AND s.document_id=? LIMIT 1'); $stmt->execute([(int)$_GET['signer_id'],(int)$doc['id']]); $signer=$stmt->fetch(); if(!$signer || $signer['status']!=='signed'){ http_response_code(404); exit('Certificado não encontrado.'); } }
    else { http_response_code(400); exit('Parâmetro inválido.'); }
    $auditStmt=db()->prepare('SELECT * FROM audit_logs WHERE document_id=? ORDER BY id ASC'); $auditStmt->execute([(int)$signer['document_id']]); $audits=$auditStmt->fetchAll();
    $file=STORAGE_PATH.'/'.$signer['file_path']; $currentHash=is_file($file)?hash_file('sha256',$file):'arquivo ausente'; $hashOk=hash_equals((string)$signer['sha256'],(string)$currentHash);
    render_header('Certificado de assinatura'); ?>
    <div class="no-print" style="margin-bottom:16px;display:flex;gap:10px;flex-wrap:wrap"><button onclick="window.print()">Imprimir/salvar PDF</button><?php if(!empty($_GET['token'])): ?><a class="button button-secondary" href="<?= h(app_url('/file?token='.rawurlencode((string)$_GET['token']))) ?>" target="_blank">Abrir contrato</a><?php endif; ?></div>
    <section class="receipt"><h1>Certificado de Evidências de Assinatura Eletrônica</h1><p>Este certificado registra evidências técnicas da assinatura eletrônica realizada na plataforma <?= h(app_name()) ?>.</p>
        <h2>Documento</h2><table><tr><th>Título</th><td><?= h($signer['title']) ?></td></tr><tr><th>Arquivo original</th><td><?= h($signer['original_filename']) ?></td></tr><tr><th>Responsável</th><td><?= h($signer['owner_name']) ?> &lt;<?= h($signer['owner_email']) ?>&gt;</td></tr><tr><th>Hash SHA-256 registrado</th><td><div class="codebox"><?= h($signer['sha256']) ?></div></td></tr><tr><th>Hash no ato</th><td><div class="codebox"><?= h($signer['document_hash_at_sign']) ?></div></td></tr><tr><th>Hash atual</th><td><div class="codebox"><?= h($currentHash) ?></div></td></tr><tr><th>Integridade atual</th><td><?= $hashOk?'OK: o arquivo atual confere com o hash registrado.':'ALERTA: o arquivo atual não confere com o hash registrado.' ?></td></tr></table>
        <h2>Signatário</h2><table><tr><th>Nome convidado</th><td><?= h($signer['name']) ?></td></tr><tr><th>E-mail convidado</th><td><?= h($signer['email']) ?></td></tr><tr><th>Nome declarado</th><td><?= h($signer['signed_name']) ?></td></tr><tr><th>CPF/CNPJ declarado</th><td><?= h($signer['signed_document_number']) ?></td></tr><tr><th>Tipo</th><td><?= h($signer['signature_type']) ?></td></tr><tr><th>IP</th><td><?= h($signer['signed_ip']) ?></td></tr><tr><th>User-Agent</th><td><?= h($signer['signed_user_agent']) ?></td></tr><tr><th>Assinado em UTC</th><td><?= h($signer['signed_at']) ?></td></tr></table>
        <h2>Assinatura capturada</h2><?php if($signer['signature_type']==='drawn' && $signer['signature_data']): ?><img alt="Assinatura" src="<?= h($signer['signature_data']) ?>" style="max-width:460px;width:100%;border:1px solid #ddd;border-radius:10px;padding:10px"><?php else: ?><div class="codebox"><?= h($signer['signature_data']) ?></div><?php endif; ?>
        <h2>Auditoria encadeada</h2><table><thead><tr><th>#</th><th>Data UTC</th><th>Evento</th><th>Hash do evento</th></tr></thead><tbody><?php foreach($audits as $a): ?><tr><td><?= (int)$a['id'] ?></td><td><?= h($a['created_at']) ?></td><td><?= h($a['event']) ?></td><td><div class="codebox"><?= h($a['event_hash']) ?></div></td></tr><?php endforeach; ?></tbody></table>
        <p class="small">Observação: esta aplicação gera evidências de assinatura eletrônica. Para assinatura qualificada, integre ICP-Brasil/GOV.BR ou provedor especializado.</p>
    </section><?php render_footer();
}
