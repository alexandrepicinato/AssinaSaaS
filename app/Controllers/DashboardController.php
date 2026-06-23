<?php
declare(strict_types=1);

function dashboard(): void
{
    $user=require_auth(); ensure_default_plans();
    $q=quota_summary($user); $plan=effective_plan_for_user($user); $mods=active_user_modules((int)$user['id']);
    $stmt=db()->prepare('SELECT status, COUNT(*) total FROM documents WHERE creator_id=? GROUP BY status'); $stmt->execute([(int)$user['id']]);
    $counts=['pending'=>0,'signed'=>0,'cancelled'=>0,'draft'=>0]; foreach($stmt->fetchAll() as $r) $counts[$r['status']]=(int)$r['total'];
    $stmt=db()->prepare('SELECT d.*, COUNT(s.id) signer_count, SUM(s.status="signed") signed_count FROM documents d LEFT JOIN signers s ON s.document_id=d.id WHERE d.creator_id=? GROUP BY d.id ORDER BY d.created_at DESC LIMIT 100');
    $stmt->execute([(int)$user['id']]); $documents=$stmt->fetchAll();
    render_header('Dashboard'); ?>
    <section class="hero">
        <div class="card">
            <h1>Contratos protegidos em modelo SaaS</h1>
            <p class="muted">Sua conta está no plano <strong><?= h($plan['name']) ?></strong><?= (int)$user['barter_enabled'] === 1 ? ' · liberado por permuta/acordo manual' : '' ?>.</p>
            <div class="pill-list">
                <span class="pill">Uso no mês: <?= (int)$q['used'] ?> / <?= $q['unlimited'] ? 'ilimitado' : (int)$q['limit'] ?></span>
                <span class="pill">Restante: <?= $q['unlimited'] ? 'ilimitado' : (int)$q['remaining'] ?></span>
                <span class="pill">Status: <?= h($user['status']) ?></span>
            </div><br>
            <a class="button" href="<?= h(app_url('/documents/new')) ?>">Enviar novo contrato</a>
        </div>
        <div class="grid grid-2">
            <div class="kpi"><span class="muted">Pendentes</span><strong><?= (int)$counts['pending'] ?></strong></div>
            <div class="kpi"><span class="muted">Assinados</span><strong><?= (int)$counts['signed'] ?></strong></div>
            <div class="kpi"><span class="muted">Cancelados</span><strong><?= (int)$counts['cancelled'] ?></strong></div>
            <div class="kpi"><span class="muted">Módulos</span><strong><?= count($mods) ?></strong></div>
        </div>
    </section>
    <?php if ($mods): ?><section class="panel" style="margin-bottom:18px;"><h2>Módulos premium liberados</h2><div class="pill-list"><?php foreach($mods as $m): ?><span class="pill"><?= h($m['name']) ?><?= $m['expires_at'] ? ' até ' . h($m['expires_at']) : '' ?></span><?php endforeach; ?></div></section><?php endif; ?>
    <section class="panel"><h2>Meus contratos</h2>
        <?php if(!$documents): ?><p class="muted">Nenhum contrato cadastrado ainda.</p><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>Título</th><th>Status</th><th>Assinaturas</th><th>Hash SHA-256</th><th>Criado</th><th>Ação</th></tr></thead><tbody>
        <?php foreach($documents as $doc): ?><tr>
            <td><?= h($doc['title']) ?><br><span class="muted small"><?= h($doc['original_filename']) ?></span></td>
            <td><span class="badge badge-<?= h($doc['status']) ?>"><?= h($doc['status']) ?></span></td>
            <td><?= (int)$doc['signed_count'] ?> / <?= (int)$doc['signer_count'] ?></td>
            <td><span class="small codebox" style="display:block;padding:8px;"><?= h($doc['sha256']) ?></span></td>
            <td><?= h($doc['created_at']) ?></td><td><a class="button button-secondary" href="<?= h(app_url('/documents/view?id='.(int)$doc['id'])) ?>">Abrir</a></td>
        </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section><?php render_footer();
}
