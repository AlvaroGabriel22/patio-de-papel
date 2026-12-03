<?php
declare(strict_types=1);

/**
 * Alinha a página com o checkout da Kiwify (02/12):
 * - nome "Kit de Natal"; rótulo do contador "Só até o Natal";
 * - entrega: o acesso chega no e-mail e os PDFs ficam na área de membros (não "PDF no e-mail");
 * - FAQ da Oficina com o preço do checkout.
 * Mexe só nesses campos; preço, bump, imagens, link do checkout e o resto do conteúdo ficam como estão.
 */
return static function (PDO $pdo, string $apiDir): void {
    $pdo->exec("UPDATE offers SET title = 'Kit de Natal'");

    $faq = [
        'É produto físico?' => 'Não. São PDFs: logo após o pagamento você recebe no e-mail o acesso à área de membros, onde baixa todos os kits.',
        'E a Oficina de Natal?' => 'É opcional: aparece no checkout por + R$ 5,00 (ou 2x de R$ 2,63). Sem ela, você recebe os 7 kits normalmente.',
    ];
    $trust = ['Na hora no seu e-mail' => 'Acesso na hora no seu e-mail'];
    $steps = ['PDFs na hora no e-mail' => 'Acesso na hora no e-mail'];

    $rows = $pdo->query("SELECT id, type, json FROM offer_blocks WHERE type IN ('hero', 'how', 'pricing', 'faq')")->fetchAll(PDO::FETCH_ASSOC);
    $upd = $pdo->prepare('UPDATE offer_blocks SET json = ? WHERE id = ?');
    foreach ($rows as $row) {
        $d = json_decode((string) $row['json'], true, 512, JSON_THROW_ON_ERROR);
        switch ($row['type']) {
            case 'hero':
                $d['trust'] = array_map(static fn ($t) => $trust[$t] ?? $t, $d['trust'] ?? []);
                break;
            case 'how':
                foreach ($d['steps'] ?? [] as $i => $s) {
                    $d['steps'][$i]['text'] = $steps[$s['text'] ?? ''] ?? ($s['text'] ?? '');
                }
                break;
            case 'pricing':
                $d['countdown_label'] = 'Só até o Natal';
                break;
            case 'faq':
                foreach ($d['items'] ?? [] as $i => $it) {
                    if (isset($faq[$it['q'] ?? ''])) {
                        $d['items'][$i]['a'] = $faq[$it['q']];
                    }
                }
                break;
        }
        $upd->execute([json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $row['id']]);
    }
};
