<?php
declare(strict_types=1);

/**
 * Ajustes (03/12): idade padronizada em "3 a 6 anos"; "Aventura no Fundo do Mar" com tags "50 brincadeiras · para as férias";
 * provas reais só com a foto 1 (saem a sequência de enfeites e a rena), com descrição fiel (folha de traçado). Mexe só nesses campos.
 */
return static function (PDO $pdo, string $apiDir): void {
    $removed = ['/img/provas/prova-2-480.webp', '/img/provas/prova-3-480.webp'];
    $rows = $pdo->query("SELECT id, type, json FROM offer_blocks")->fetchAll(PDO::FETCH_ASSOC);
    $upd = $pdo->prepare('UPDATE offer_blocks SET json = ? WHERE id = ?');
    foreach ($rows as $row) {
        $raw = (string) $row['json'];
        $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        // Idade em qualquer texto do bloco
        array_walk_recursive($d, static function (&$v): void {
            if (is_string($v)) {
                $v = preg_replace('/\b3 a 7 anos\b/u', '3 a 6 anos', $v);
            }
        });
        if ($row['type'] === 'kits') {
            foreach ($d['items'] ?? [] as $i => $k) {
                if (($k['name'] ?? '') === 'Aventura no Fundo do Mar') {
                    $d['items'][$i]['tags'] = '50 brincadeiras · para as férias';
                }
            }
        }
        if ($row['type'] === 'proofs') {
            $d['images'] = array_values(array_filter($d['images'] ?? [], static fn ($img) => !in_array($img['src'] ?? '', $removed, true)));
            foreach ($d['images'] as $i => $img) {
                if (($img['src'] ?? '') === '/img/provas/prova-1-480.webp') {
                    $d['images'][$i]['alt'] = 'Criança faz uma folha de traçado pontilhado com lápis, acompanhada pela professora';
                }
            }
        }
        $new = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (json_decode($new, true) != json_decode($raw, true)) {
            $upd->execute([$new, $row['id']]);
        }
    }
};
