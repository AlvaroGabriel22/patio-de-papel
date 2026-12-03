<?php
declare(strict_types=1);

namespace KitNatal\Content;

/**
 * Schema dos blocos editáveis da página de vendas.
 * O painel monta os formulários a partir dele (GET /api/admin/blocks) e a API valida toda gravação com ele.
 *
 * Tipos de campo: text, textarea, image, select, int, strings (lista de textos), items (lista de objetos).
 */
final class BlockSchema
{
    /** Imagens enviadas pelo painel ou as da campanha publicadas com o site (/img/…). Nada de link externo. */
    public const IMAGE_PATTERN = '#^(/api/public/media/[a-f0-9]{32}\.(webp|png|jpg)|/img/(provas/)?[a-z0-9-]+\.(webp|png|jpg))$#';

    /** @return array<string,array{label:string,help?:string,fields:list<array<string,mixed>>}> */
    public static function all(): array
    {
        $title = ['key' => 'title', 'label' => 'Título da seção', 'type' => 'text', 'max' => 120, 'required' => true];

        return [
            'hero' => ['label' => 'Topo (hero)', 'fields' => [
                ['key' => 'eyebrow', 'label' => 'Selo acima do título', 'type' => 'text', 'max' => 80],
                ['key' => 'headline', 'label' => 'Promessa (título principal)', 'type' => 'text', 'max' => 160, 'required' => true],
                ['key' => 'highlight', 'label' => 'Trecho do título em destaque', 'type' => 'text', 'max' => 120, 'help' => 'Copie exatamente um pedaço do título. Ele aparece em vermelho com o rabisco amarelo.'],
                ['key' => 'sub', 'label' => 'Subtítulo', 'type' => 'textarea', 'max' => 400],
                ['key' => 'cta', 'label' => 'Texto do botão', 'type' => 'text', 'max' => 60, 'required' => true],
                ['key' => 'tags', 'label' => 'Palavras-chave (aparecem como etiquetas)', 'type' => 'strings', 'max' => 24, 'max_items' => 6],
                ['key' => 'image', 'label' => 'Imagem do topo', 'type' => 'image', 'help' => 'Padrão: as capas dos kits em leque. Sem imagem, a página mostra a ilustração padrão.'],
                ['key' => 'trust', 'label' => 'Selos de confiança', 'type' => 'strings', 'max' => 60, 'max_items' => 4],
            ]],
            'kits' => ['label' => 'Kits (o que a pessoa recebe)', 'help' => 'Capas e etiquetas. A página soma as páginas e mostra o preço por kit automaticamente.', 'fields' => [
                $title,
                ['key' => 'sub', 'label' => 'Texto curto', 'type' => 'text', 'max' => 120],
                ['key' => 'items', 'label' => 'Kits', 'type' => 'items', 'max_items' => 12, 'fields' => [
                    ['key' => 'image', 'label' => 'Capa', 'type' => 'image', 'required' => true],
                    ['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'max' => 60, 'required' => true],
                    ['key' => 'tags', 'label' => 'Etiquetas (ex.: pintar · recortar)', 'type' => 'text', 'max' => 60],
                    ['key' => 'pages', 'label' => 'Páginas', 'type' => 'int'],
                    ['key' => 'badge', 'label' => 'Selo', 'type' => 'select', 'options' => ['bonus' => 'Bônus', 'novo' => 'Novo']],
                    ['key' => 'value', 'label' => 'Valor riscado (só bônus, ex.: R$ 19,90)', 'type' => 'text', 'max' => 20, 'help' => 'Aparece riscado com "Grátis hoje" nos bônus.'],
                ]],
            ]],
            'pains' => ['label' => 'Dores ("Você já passou por isso?")', 'help' => 'Frases curtas. Sem itens, a seção fica oculta.', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Situações', 'type' => 'strings', 'max' => 120, 'max_items' => 5],
            ]],
            'audience' => ['label' => 'Para quem é', 'help' => 'Sem itens, a seção fica oculta.', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Para quem', 'type' => 'strings', 'max' => 120, 'max_items' => 6],
            ]],
            'proofs' => ['label' => 'Provas reais (fotos)', 'help' => 'Só fotos reais, com autorização de quem aparece (crianças: dos responsáveis). Sem fotos, a seção fica oculta.', 'fields' => [
                $title,
                ['key' => 'caption', 'label' => 'Legenda', 'type' => 'text', 'max' => 160],
                ['key' => 'images', 'label' => 'Fotos', 'type' => 'items', 'max_items' => 12, 'fields' => [
                    ['key' => 'src', 'label' => 'Foto', 'type' => 'image', 'required' => true],
                    ['key' => 'alt', 'label' => 'Descrição da foto (sem nomes)', 'type' => 'text', 'max' => 160, 'required' => true],
                    ['key' => 'width', 'label' => 'Largura', 'type' => 'int', 'hidden' => true],
                    ['key' => 'height', 'label' => 'Altura', 'type' => 'int', 'hidden' => true],
                ]],
            ]],
            'moments' => ['label' => 'Momentos (emoção)', 'help' => 'Imagem + 2 ou 3 palavras. Menos texto, mais imagem.', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Momentos', 'type' => 'items', 'max_items' => 6, 'fields' => [
                    ['key' => 'image', 'label' => 'Imagem', 'type' => 'image', 'required' => true],
                    ['key' => 'label', 'label' => 'Palavras', 'type' => 'text', 'max' => 30, 'required' => true],
                ]],
            ]],
            'bump' => ['label' => 'Order bump (aviso do extra no checkout)', 'help' => 'Só um aviso na página: o order bump em si é configurado no checkout da Kiwify.', 'fields' => [
                ['key' => 'enabled', 'label' => 'Aviso', 'type' => 'select', 'options' => ['sim' => 'Ligado', 'nao' => 'Desligado'], 'required' => true],
                ['key' => 'eyebrow', 'label' => 'Selo', 'type' => 'text', 'max' => 40],
                ['key' => 'title', 'label' => 'Nome do extra', 'type' => 'text', 'max' => 60, 'required' => true],
                ['key' => 'price_text', 'label' => 'Preço (texto)', 'type' => 'text', 'max' => 20, 'required' => true],
                ['key' => 'tags', 'label' => 'Etiquetas', 'type' => 'text', 'max' => 80],
                ['key' => 'image', 'label' => 'Capa', 'type' => 'image'],
                ['key' => 'text', 'label' => 'Texto curto', 'type' => 'text', 'max' => 80],
            ]],
            'skills' => ['label' => 'Habilidades', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Habilidades', 'type' => 'items', 'max_items' => 9, 'fields' => [
                    ['key' => 'icon', 'label' => 'Ícone', 'type' => 'select', 'options' => [
                        'hand' => 'Mão', 'numbers' => '123', 'letters' => 'ABC', 'puzzle' => 'Quebra-cabeça', 'heart' => 'Coração', 'palette' => 'Paleta',
                    ], 'required' => true],
                    ['key' => 'title', 'label' => 'Habilidade', 'type' => 'text', 'max' => 80, 'required' => true],
                    ['key' => 'text', 'label' => 'Descrição', 'type' => 'textarea', 'max' => 200],
                ]],
            ]],
            'how' => ['label' => 'Como funciona', 'fields' => [
                $title,
                ['key' => 'steps', 'label' => 'Passos', 'type' => 'items', 'max_items' => 5, 'fields' => [
                    ['key' => 'title', 'label' => 'Passo', 'type' => 'text', 'max' => 60, 'required' => true],
                    ['key' => 'text', 'label' => 'Descrição', 'type' => 'textarea', 'max' => 200],
                ]],
            ]],
            'gallery' => ['label' => 'Galeria', 'help' => 'Sem imagens, a seção fica oculta.', 'fields' => [
                $title,
                ['key' => 'images', 'label' => 'Imagens', 'type' => 'items', 'max_items' => 12, 'fields' => [
                    ['key' => 'src', 'label' => 'Imagem', 'type' => 'image', 'required' => true],
                    ['key' => 'alt', 'label' => 'Descrição da imagem (acessibilidade)', 'type' => 'text', 'max' => 160, 'required' => true],
                    ['key' => 'width', 'label' => 'Largura', 'type' => 'int', 'hidden' => true],
                    ['key' => 'height', 'label' => 'Altura', 'type' => 'int', 'hidden' => true],
                ]],
            ]],
            'bonus' => ['label' => 'Bônus', 'help' => 'Sem bônus, a seção fica oculta.', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Bônus', 'type' => 'items', 'max_items' => 6, 'fields' => [
                    ['key' => 'title', 'label' => 'Nome do bônus', 'type' => 'text', 'max' => 80, 'required' => true],
                    ['key' => 'text', 'label' => 'Descrição', 'type' => 'textarea', 'max' => 240],
                ]],
            ]],
            'testimonials' => ['label' => 'Depoimentos', 'help' => 'Só depoimentos reais, com autorização. Sem depoimentos, a seção fica oculta.', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Depoimentos', 'type' => 'items', 'max_items' => 12, 'fields' => [
                    ['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'max' => 80, 'required' => true],
                    ['key' => 'text', 'label' => 'Depoimento', 'type' => 'textarea', 'max' => 500, 'required' => true],
                ]],
            ]],
            'pricing' => ['label' => 'Preço e contador', 'help' => 'Valores e data do contador ficam na aba "Oferta".', 'fields' => [
                $title,
                ['key' => 'includes', 'label' => 'O que está incluso', 'type' => 'strings', 'max' => 100, 'max_items' => 8],
                ['key' => 'cta', 'label' => 'Texto do botão', 'type' => 'text', 'max' => 60, 'required' => true],
                ['key' => 'note', 'label' => 'Observação abaixo do botão', 'type' => 'text', 'max' => 160],
                ['key' => 'countdown_label', 'label' => 'Texto acima do contador', 'type' => 'text', 'max' => 80],
            ]],
            'guarantee' => ['label' => 'Garantia', 'fields' => [
                $title,
                ['key' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'max' => 500, 'required' => true],
            ]],
            'faq' => ['label' => 'Perguntas frequentes', 'fields' => [
                $title,
                ['key' => 'items', 'label' => 'Perguntas', 'type' => 'items', 'max_items' => 15, 'fields' => [
                    ['key' => 'q', 'label' => 'Pergunta', 'type' => 'text', 'max' => 160, 'required' => true],
                    ['key' => 'a', 'label' => 'Resposta', 'type' => 'textarea', 'max' => 800, 'required' => true],
                ]],
            ]],
            'popup' => ['label' => 'Popup do brinde (WhatsApp)', 'help' => 'Oferece o PDF de brinde em troca do WhatsApp. O PDF é o mesmo configurado na aba WhatsApp; sem ele, o popup não aparece. Aparece 1 vez por visita: no computador quando o mouse sai pelo topo; no celular depois de 25 s ou 60% de rolagem.', 'fields' => [
                ['key' => 'enabled', 'label' => 'Popup', 'type' => 'select', 'options' => ['sim' => 'Ligado', 'nao' => 'Desligado'], 'required' => true],
                ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'max' => 120, 'required' => true],
                ['key' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'max' => 300],
                ['key' => 'cta', 'label' => 'Texto do botão', 'type' => 'text', 'max' => 60, 'required' => true],
                ['key' => 'consent_text', 'label' => 'Texto do consentimento (LGPD)', 'type' => 'textarea', 'max' => 500, 'required' => true,
                    'help' => 'Aparece ao lado da caixinha (desmarcada) e é gravado junto com cada lead como prova do consentimento. Diga a finalidade e como sair.'],
                ['key' => 'success_title', 'label' => 'Título depois do envio', 'type' => 'text', 'max' => 120, 'required' => true],
                ['key' => 'success_text', 'label' => 'Texto depois do envio', 'type' => 'textarea', 'max' => 300],
                ['key' => 'download_label', 'label' => 'Texto do botão de download', 'type' => 'text', 'max' => 60, 'required' => true],
            ]],
        ];
    }

    /**
     * Valida e limpa os dados de um bloco. Campos fora do schema são descartados.
     * @param array<mixed> $data
     * @return array{0:array<string,mixed>,1:array<string,string>} [dados limpos, erros por caminho]
     */
    public static function validate(string $type, array $data): array
    {
        $schema = self::all()[$type] ?? null;
        if ($schema === null) {
            return [[], ['_' => 'Tipo de bloco desconhecido.']];
        }
        $errors = [];
        $clean = self::validateFields($schema['fields'], $data, '', $errors);

        if ($type === 'hero' && ($clean['highlight'] ?? '') !== '' && !str_contains((string) $clean['headline'], (string) $clean['highlight'])) {
            $errors['highlight'] = 'O destaque precisa ser um trecho exato do título.';
        }
        return [$clean, $errors];
    }

    /**
     * @param list<array<string,mixed>> $fields
     * @param array<mixed> $data
     * @param array<string,string> $errors
     * @return array<string,mixed>
     */
    private static function validateFields(array $fields, array $data, string $prefix, array &$errors): array
    {
        $out = [];
        foreach ($fields as $f) {
            $key = $f['key'];
            $path = $prefix . $key;
            $value = $data[$key] ?? null;
            $required = (bool) ($f['required'] ?? false);

            switch ($f['type']) {
                case 'text':
                case 'textarea':
                    $v = is_scalar($value) ? self::cleanText((string) $value, $f['type'] === 'textarea') : '';
                    if ($required && $v === '') {
                        $errors[$path] = 'Obrigatório.';
                    } elseif (mb_strlen($v) > $f['max']) {
                        $errors[$path] = "Máximo de {$f['max']} caracteres.";
                    }
                    $out[$key] = $v;
                    break;

                case 'select':
                    $v = is_string($value) ? $value : '';
                    if (!array_key_exists($v, $f['options'])) {
                        if ($required || $v !== '') {
                            $errors[$path] = 'Opção inválida.';
                        }
                    }
                    $out[$key] = $v;
                    break;

                case 'image':
                    $v = is_string($value) ? trim($value) : '';
                    if ($v === '') {
                        if ($required) {
                            $errors[$path] = 'Escolha uma imagem.';
                        }
                        $out[$key] = null;
                    } elseif (!preg_match(self::IMAGE_PATTERN, $v)) {
                        $errors[$path] = 'Use uma imagem enviada na aba Mídia.';
                        $out[$key] = null;
                    } else {
                        $out[$key] = $v;
                    }
                    break;

                case 'int':
                    $out[$key] = is_numeric($value) && (int) $value > 0 && (int) $value <= 10000 ? (int) $value : null;
                    break;

                case 'strings':
                    $list = is_array($value) ? array_values($value) : [];
                    $list = array_values(array_filter(array_map(
                        static fn ($s) => is_scalar($s) ? self::cleanText((string) $s, false) : '',
                        $list,
                    ), static fn ($s) => $s !== ''));
                    if (count($list) > $f['max_items']) {
                        $errors[$path] = "Máximo de {$f['max_items']} itens.";
                    }
                    foreach ($list as $i => $s) {
                        if (mb_strlen($s) > $f['max']) {
                            $errors["{$path}.{$i}"] = "Máximo de {$f['max']} caracteres.";
                        }
                    }
                    $out[$key] = $list;
                    break;

                case 'items':
                    $list = is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
                    if (count($list) > $f['max_items']) {
                        $errors[$path] = "Máximo de {$f['max_items']} itens.";
                    }
                    $items = [];
                    foreach ($list as $i => $item) {
                        $items[] = self::validateFields($f['fields'], $item, "{$path}.{$i}.", $errors);
                    }
                    $out[$key] = $items;
                    break;
            }
        }
        return $out;
    }

    /** Remove caracteres de controle (mantém quebra de linha só em textarea) e espaços nas pontas. */
    public static function cleanText(string $s, bool $multiline): string
    {
        $s = str_replace("\r\n", "\n", $s);
        $s = preg_replace($multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', '', $s) ?? '';
        return trim($s);
    }
}
