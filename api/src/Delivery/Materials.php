<?php
declare(strict_types=1);

namespace KitNatal\Delivery;

/**
 * Os PDFs entregues por e-mail. Os arquivos ficam em STORAGE_DIR/entregaveis/ (fora do public_html),
 * com exatamente estes nomes.
 */
final class Materials
{
    /** slug => [título, arquivo, grupo] — na ordem do e-mail */
    public const ALL = [
        'brincadeiras-de-natal' => ['Brincadeiras de Natal', 'Kit_Brincadeiras_de_Natal.pdf', 'kit'],
        'brincar-juntos-no-natal' => ['Brincar Juntos no Natal', 'Kit_Brincar_Juntos_no_Natal.pdf', 'kit'],
        'festa-de-jogos-de-natal' => ['Festa de Jogos de Natal', 'Kit_Festa_de_Jogos_de_Natal.pdf', 'kit'],
        'o-natal-de-jesus' => ['O Natal de Jesus', 'Kit_O_Natal_de_Jesus.pdf', 'kit'],
        'aventura-no-fundo-do-mar' => ['Aventura no Fundo do Mar', 'Kit_Aventura_no_Fundo_do_Mar.pdf', 'bonus'],
        'jornada-ate-o-natal' => ['Jornada até o Natal', 'Calendario_Jornada_ate_o_Natal.pdf', 'bonus'],
        'cartinha-para-o-papai-noel' => ['Cartinha para o Papai Noel', 'Cartinha_para_o_Papai_Noel.pdf', 'bonus'],
        'oficina-de-natal' => ['Oficina de Natal', 'Kit_Oficina_de_Natal.pdf', 'oficina'],
    ];

    /** Kit de Natal = 4 kits + 3 bônus. */
    public static function kit(): array
    {
        return array_keys(array_filter(self::ALL, static fn ($m) => $m[2] !== 'oficina'));
    }

    public static function title(string $slug): string
    {
        return self::ALL[$slug][0] ?? $slug;
    }

    public static function group(string $slug): string
    {
        return self::ALL[$slug][2] ?? '';
    }

    public static function path(string $dir, string $slug): ?string
    {
        $file = self::ALL[$slug][1] ?? null;
        $full = $file ? rtrim($dir, '/') . '/' . $file : null;
        return $full && is_file($full) ? $full : null;
    }

    /**
     * O que um pedido aprovado dá direito a receber.
     * Produtos identificados pelo ID da Kiwify (KIWIFY_PRODUCT_KIT / KIWIFY_PRODUCT_OFICINA, vírgula para vários).
     * Sem os IDs configurados: "Oficina" no nome = Oficina de Natal; qualquer outro produto = Kit de Natal.
     *
     * @param array{product_id:?string,product_name:?string} $main  produto principal do pedido
     * @param list<array{product_id:?string,product_name:?string}> $all  todos os produtos achados no pedido (principal + bumps)
     * @param list<string> $kitIds
     * @param list<string> $oficinaIds
     * @return list<string> slugs
     */
    public static function forOrder(array $main, array $all, array $kitIds, array $oficinaIds): array
    {
        $isOficina = static fn (array $p) => $oficinaIds
            ? in_array((string) $p['product_id'], $oficinaIds, true)
            : (bool) preg_match('/oficina/i', (string) $p['product_name']);
        $isKit = static fn (array $p) => $kitIds
            ? in_array((string) $p['product_id'], $kitIds, true)
            : !$isOficina($p) && ($p['product_id'] !== null || $p['product_name'] !== null);

        $out = $isKit($main) ? self::kit() : [];
        foreach ($all as $p) {
            if ($isOficina($p)) {
                $out[] = 'oficina-de-natal';
                break;
            }
        }
        return array_values(array_unique($out));
    }
}
