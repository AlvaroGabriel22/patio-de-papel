<?php
declare(strict_types=1);

/**
 * Página (03/12): copy nova do topo, "4 kits + 3 bônus", valor riscado nos bônus, entrega por e-mail,
 * seções novas (dores antes dos kits, "Para quem é" depois dos momentos) e fotos reais no lugar dos depoimentos vazios.
 * Mexe só nos campos citados; preço, link do checkout, imagens e o resto ficam como estão. Pode rodar de novo sem duplicar.
 */
return static function (PDO $pdo, string $apiDir): void {
    $json = static fn (array $d) => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $entrega = 'Acesso na hora: você recebe no e-mail o link da área de membros e os links para baixar os PDFs.';
    $entregaCurta = 'Acesso na hora: área de membros + PDFs no e-mail';
    $bonusValues = ['Aventura no Fundo do Mar' => 'R$ 19,90', 'Jornada até o Natal' => 'R$ 9,90', 'Cartinha para o Papai Noel' => 'R$ 9,90'];
    $faq = [
        'É produto físico?' => 'Não. São PDFs para imprimir. Logo após o pagamento você recebe no e-mail o acesso à área de membros e os links para baixar todos os kits.',
        'E a Oficina de Natal?' => 'É opcional: aparece no checkout por + R$ 5,00 (ou 2x de R$ 2,63). Sem ela, você recebe os 7 kits normalmente.',
    ];
    $new = [
        'pains' => ['title' => 'Você já passou por isso?', 'items' => [
            'Seu filho pede o celular porque não tem o que fazer',
            'As ideias da internet pedem material que você não tem',
            'No fim de ano, falta tempo para inventar brincadeira',
        ]],
        'audience' => ['title' => 'Para quem é', 'items' => [
            'Mães, pais e avós que querem um Natal com menos tela',
            'Professoras de educação infantil',
            'Catequistas e ministros infantis',
        ]],
        'proofs' => ['title' => 'Em sala de aula de verdade', 'caption' => 'Atividades dos nossos kits aplicadas por uma professora de educação infantil.', 'images' => [
            ['src' => '/img/provas/prova-1-480.webp', 'alt' => 'Criança faz uma folha de traçado pontilhado com lápis, acompanhada pela professora', 'width' => 480, 'height' => 520],
            ['src' => '/img/provas/prova-2-480.webp', 'alt' => 'Criança completa uma sequência de enfeites de Natal com lápis de cor', 'width' => 480, 'height' => 640],
            ['src' => '/img/provas/prova-3-480.webp', 'alt' => 'Criança pinta uma rena e um boneco de neve com lápis de cor', 'width' => 480, 'height' => 520],
        ]],
    ];

    foreach ($pdo->query('SELECT id FROM offers')->fetchAll(PDO::FETCH_COLUMN) as $offerId) {
        $st = $pdo->prepare('SELECT id, type, json, sort FROM offer_blocks WHERE offer_id = ? ORDER BY sort, id');
        $st->execute([$offerId]);
        $blocks = $st->fetchAll(PDO::FETCH_ASSOC);
        $byType = [];
        foreach ($blocks as $b) {
            $byType[$b['type']] ??= $b;
        }
        $upd = $pdo->prepare('UPDATE offer_blocks SET json = ? WHERE id = ?');

        foreach ($blocks as $b) {
            $d = json_decode((string) $b['json'], true, 512, JSON_THROW_ON_ERROR);
            switch ($b['type']) {
                case 'hero':
                    $d['headline'] = 'O Natal inteiro para imprimir';
                    $d['highlight'] = 'para imprimir';
                    $d['sub'] = '4 kits + 3 bônus, 142 páginas de pintar, recortar e jogar. Usado de verdade em sala de aula.';
                    $d['trust'] = array_map(static fn ($t) => preg_match('/e-?mail/i', (string) $t) ? $entregaCurta : $t, $d['trust'] ?? []);
                    break;
                case 'how':
                    foreach ($d['steps'] ?? [] as $i => $s) {
                        if (preg_match('/e-?mail/i', (string) ($s['text'] ?? ''))) {
                            $d['steps'][$i]['text'] = $entregaCurta;
                        }
                    }
                    break;
                case 'kits':
                    $d['title'] = '4 kits de Natal + 3 bônus';
                    $d['sub'] = '7 materiais, 142 páginas';
                    foreach ($d['items'] ?? [] as $i => $k) {
                        if (($k['badge'] ?? '') === 'bonus' && isset($bonusValues[$k['name'] ?? ''])) {
                            $d['items'][$i]['value'] = $bonusValues[$k['name']];
                        }
                    }
                    break;
                case 'pricing':
                    $d['includes'] = array_map(static function ($t) use ($entrega) {
                        $t = (string) $t;
                        if (preg_match('/^7 kits/i', $t)) {
                            return '4 kits de Natal + 3 bônus (7 materiais, 142 páginas)';
                        }
                        return preg_match('/^acesso na hora/i', $t) ? $entrega : $t;
                    }, $d['includes'] ?? []);
                    break;
                case 'faq':
                    foreach ($d['items'] ?? [] as $i => $it) {
                        if (isset($faq[$it['q'] ?? ''])) {
                            $d['items'][$i]['a'] = $faq[$it['q']];
                        }
                    }
                    break;
                default:
                    continue 2;
            }
            $upd->execute([$json($d), $b['id']]);
        }

        // Seções novas (só se ainda não existem): dores antes dos kits, "Para quem é" depois dos momentos,
        // fotos reais no lugar dos depoimentos (que estavam vazios).
        $ins = $pdo->prepare('INSERT INTO offer_blocks (offer_id, type, json, sort) VALUES (?, ?, ?, ?)');
        $sortOf = static fn (string $type, int $fallback) => isset($byType[$type]) ? (int) $byType[$type]['sort'] : $fallback;
        if (!isset($byType['pains'])) {
            $ins->execute([$offerId, 'pains', $json($new['pains']), $sortOf('kits', 20) - 1]);
        }
        if (!isset($byType['audience'])) {
            $ins->execute([$offerId, 'audience', $json($new['audience']), $sortOf('moments', 30) + 1]);
        }
        if (!isset($byType['proofs'])) {
            $sort = $sortOf('testimonials', $sortOf('pricing', 80) - 1);
            $ins->execute([$offerId, 'proofs', $json($new['proofs']), $sort]);
            if (isset($byType['testimonials'])) {
                $t = json_decode((string) $byType['testimonials']['json'], true) ?: [];
                if (empty($t['items'])) {
                    $pdo->prepare('DELETE FROM offer_blocks WHERE id = ?')->execute([$byType['testimonials']['id']]);
                }
            }
        }
    }
};
