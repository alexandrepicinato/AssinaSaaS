<?php
declare(strict_types=1);

function signer_by_token(string $token): ?array
{
    $stmt = db()->prepare('SELECT s.*, d.title, d.file_path, d.original_filename, d.sha256, d.status AS document_status, d.created_at AS document_created_at, u.name AS owner_name, u.email AS owner_email FROM signers s INNER JOIN documents d ON d.id = s.document_id INNER JOIN users u ON u.id = d.creator_id WHERE s.token_hash = ? LIMIT 1');
    $stmt->execute([token_hash($token)]);
    return $stmt->fetch() ?: null;
}
function document_for_owner(int $documentId, int $ownerId): ?array
{
    $stmt = db()->prepare('SELECT d.*, u.name AS owner_name, u.email AS owner_email FROM documents d INNER JOIN users u ON u.id = d.creator_id WHERE d.id = ? AND d.creator_id = ? LIMIT 1');
    $stmt->execute([$documentId, $ownerId]);
    return $stmt->fetch() ?: null;
}
function document_for_admin_or_owner(int $documentId, array $user): ?array
{
    if (is_admin($user)) {
        $stmt = db()->prepare('SELECT d.*, u.name AS owner_name, u.email AS owner_email FROM documents d INNER JOIN users u ON u.id = d.creator_id WHERE d.id = ? LIMIT 1');
        $stmt->execute([$documentId]);
        return $stmt->fetch() ?: null;
    }
    return document_for_owner($documentId, (int)$user['id']);
}
function signers_for_document(int $documentId): array
{
    $stmt = db()->prepare('SELECT * FROM signers WHERE document_id = ? ORDER BY id ASC');
    $stmt->execute([$documentId]);
    return $stmt->fetchAll();
}
