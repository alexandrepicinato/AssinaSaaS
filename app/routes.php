<?php
declare(strict_types=1);

function route(string $method, string $path): void
{
    $map = [
        ['GET','/','dashboard'],
        ['GET','/setup-admin','setup_admin_form'], ['POST','/setup-admin','setup_admin_submit'],
        ['GET','/register','register_form'], ['POST','/register','register_submit'],
        ['GET','/login','login_form'], ['POST','/login','login_submit'], ['POST','/logout','logout_submit'],
        ['GET','/documents/new','document_new_form'], ['POST','/documents','document_create'],
        ['GET','/documents/view','document_view'], ['POST','/documents/cancel','document_cancel'],
        ['GET','/file','file_download'], ['GET','/sign','sign_form'], ['POST','/sign','sign_submit'], ['GET','/receipt','receipt_view'],
        ['GET','/admin','admin_dashboard'], ['GET','/admin/users','admin_users'], ['GET','/admin/users/edit','admin_user_edit'], ['POST','/admin/users/update','admin_user_update'],
        ['GET','/admin/plans','admin_plans'], ['POST','/admin/plans/save','admin_plan_save'],
        ['GET','/admin/modules','admin_modules'], ['POST','/admin/modules/save','admin_module_save'],
    ];
    foreach ($map as [$m, $p, $fn]) if ($method === $m && $path === $p) { $fn(); return; }
    http_response_code(404); render_header('Página não encontrada'); echo '<div class="panel"><h1>404</h1><p class="muted">Página não encontrada.</p></div>'; render_footer();
}
