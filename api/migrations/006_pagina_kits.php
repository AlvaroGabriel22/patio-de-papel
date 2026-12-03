<?php
declare(strict_types=1);

/**
 * Página nova (30/11): sai o calendário de portinhas, entram as capas dos kits, os momentos e o aviso do order bump.
 *
 * Conteúdo é dado do cliente, então esta migration é cuidadosa:
 * - se a página ainda tem o texto original do seed (ninguém editou o hero), troca todos os blocos pelo conteúdo novo
 *   do seed — menos o popup, que é mantido como está;
 * - se alguém já editou pelo painel, só remove o calendário e acrescenta os blocos novos que faltarem.
 * A tabela `days` não é tocada.
 */
return static function (PDO $pdo, string $apiDir): void {
    $seed = require $apiDir . '/seeds/offer.php';
    $newBlocks = array_values(array_filter($seed['blocks'], static fn ($b) => $b['type'] !== 'popup'));
    $originalHeadline = '20 dias de Natal com uma atividade nova por dia';
    $json = static fn (array $d) => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    foreach ($pdo->query('SELECT id FROM offers')->fetchAll(PDO::FETCH_COLUMN) as $offerId) {
        $hero = $pdo->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(json, '$.headline')) FROM offer_blocks WHERE offer_id = ? AND type = 'hero' LIMIT 1");
        $hero->execute([$offerId]);
        $untouched = $hero->fetchColumn() === $originalHeadline;

        $ins = $pdo->prepare('INSERT INTO offer_blocks (offer_id, type, json, sort) VALUES (?, ?, ?, ?)');
        if ($untouched) {
            $pdo->prepare("DELETE FROM offer_blocks WHERE offer_id = ? AND type <> 'popup'")->execute([$offerId]);
            foreach ($newBlocks as $i => $b) {
                $ins->execute([$offerId, $b['type'], $json($b['data']), ($i + 1) * 10]);
            }
            continue;
        }

        $pdo->prepare("DELETE FROM offer_blocks WHERE offer_id = ? AND type = 'calendar'")->execute([$offerId]);
        $sorts = ['kits' => 15, 'moments' => 25, 'bump' => 75];
        foreach ($newBlocks as $b) {
            if (!isset($sorts[$b['type']])) {
                continue;
            }
            $exists = $pdo->prepare('SELECT COUNT(*) FROM offer_blocks WHERE offer_id = ? AND type = ?');
            $exists->execute([$offerId, $b['type']]);
            if ((int) $exists->fetchColumn() === 0) {
                $ins->execute([$offerId, $b['type'], $json($b['data']), $sorts[$b['type']]]);
            }
        }
    }
};
