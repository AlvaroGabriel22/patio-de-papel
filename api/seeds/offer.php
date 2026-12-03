<?php
declare(strict_types=1);

/*
 * Seed da oferta inicial.
 * ATENÇÃO: todo texto, preço, data e link abaixo é RASCUNHO / PLACEHOLDER para aprovação.
 * - Os 20 dias precisam bater com o PDF real.
 * - Preço, preço "de", contador e checkout_url precisam vir da Kiwify.
 * - Bônus precisam existir de verdade no produto da Kiwify.
 * Depois da S2, tudo isso é editado pelo painel.
 */

return [
    'offer' => [
        'slug' => 'kit-natal-20-dias',
        'title' => 'Kit de Natal',
        'price_cents' => 1990,      // PLACEHOLDER
        'compare_cents' => 4700,    // PLACEHOLDER
        'discount_enabled' => 1,
        'checkout_url' => 'https://pay.kiwify.com.br/SEU-LINK-AQUI', // PLACEHOLDER
        'countdown_until' => '2026-12-25 02:59:00', // UTC = 24/12 23:59 em Brasília
    ],

    // Página "campeã" (30/11): capas no lugar do calendário, palavras-chave, emoção, valor mostrado por números reais.
    'blocks' => [
        ['type' => 'hero', 'data' => [
            'eyebrow' => 'Natal 2026 · 3 a 6 anos',
            'headline' => 'O Natal inteiro para imprimir',
            'highlight' => 'para imprimir',
            'sub' => '4 kits + 3 bônus, 142 páginas de pintar, recortar e jogar. Usado de verdade em sala de aula.',
            'tags' => ['pintar', 'recortar', 'jogar', 'criar', 'brincar juntos'],
            'cta' => 'Quero o Natal completo',
            'image' => '/img/hero-kits-480.webp',
            'trust' => ['Acesso na hora: área de membros + PDFs no e-mail', 'Imprima quantas vezes quiser', 'Pix ou cartão'],
        ]],
        ['type' => 'pains', 'data' => [
            'title' => 'Você já passou por isso?',
            'items' => [
                'Seu filho pede o celular porque não tem o que fazer',
                'As ideias da internet pedem material que você não tem',
                'No fim de ano, falta tempo para inventar brincadeira',
            ],
        ]],
        ['type' => 'kits', 'data' => [
            'title' => '4 kits de Natal + 3 bônus',
            'sub' => '7 materiais, 142 páginas',
            'items' => [
                ['image' => '/img/capa-brincadeiras-de-natal-300.webp', 'name' => 'Brincadeiras de Natal', 'tags' => 'pintar · labirintos · letras · números', 'pages' => 16, 'badge' => ''],
                ['image' => '/img/capa-brincar-juntos-no-natal-300.webp', 'name' => 'Brincar Juntos no Natal', 'tags' => 'cartas · dados · jogos em família', 'pages' => 21, 'badge' => ''],
                ['image' => '/img/capa-festa-de-jogos-de-natal-300.webp', 'name' => 'Festa de Jogos de Natal', 'tags' => 'festa em casa · 20 atividades', 'pages' => 20, 'badge' => ''],
                ['image' => '/img/capa-o-natal-de-jesus-300.webp', 'name' => 'O Natal de Jesus', 'tags' => 'pintar · recortar · aprender', 'pages' => 30, 'badge' => ''],
                ['image' => '/img/capa-aventura-no-fundo-do-mar-300.webp', 'name' => 'Aventura no Fundo do Mar', 'tags' => '50 brincadeiras · para as férias', 'pages' => 50, 'badge' => 'bonus', 'value' => 'R$ 19,90'],
                ['image' => '/img/capa-calendario-jornada-ate-o-natal-300.webp', 'name' => 'Jornada até o Natal', 'tags' => 'contagem regressiva', 'pages' => 2, 'badge' => 'bonus', 'value' => 'R$ 9,90'],
                ['image' => '/img/capa-cartinha-para-o-papai-noel-300.webp', 'name' => 'Cartinha para o Papai Noel', 'tags' => 'desenhar · sonhar · pedir', 'pages' => 3, 'badge' => 'bonus', 'value' => 'R$ 9,90'],
            ],
        ]],
        ['type' => 'moments', 'data' => [
            'title' => 'Momentos que ficam',
            'items' => [
                ['image' => '/img/momento-familia-na-mesa-360.webp', 'label' => 'Família na mesa'],
                ['image' => '/img/momento-magia-do-natal-360.webp', 'label' => 'Magia do Natal'],
                ['image' => '/img/momento-festa-em-casa-360.webp', 'label' => 'Festa em casa'],
                ['image' => '/img/momento-fe-e-tradicao-360.webp', 'label' => 'Fé e tradição'],
            ],
        ]],
        ['type' => 'audience', 'data' => [
            'title' => 'Para quem é',
            'items' => [
                'Mães, pais e avós que querem um Natal com menos tela',
                'Professoras de educação infantil',
                'Catequistas e ministros infantis',
            ],
        ]],
        ['type' => 'gallery', 'data' => [
            'title' => 'Espie por dentro',
            'images' => [
                ['src' => '/img/miolo-01-280.webp', 'alt' => 'Advento da gentileza: cartas coloridas com pequenas boas ações', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-02-280.webp', 'alt' => 'Traçado da palavra NOEL', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-03-280.webp', 'alt' => 'Peões e cartas para o jogo de Natal', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-04-280.webp', 'alt' => 'Mímica de Natal: cartas com desenhos', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-05-280.webp', 'alt' => 'Os três reis magos para colorir', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-06-280.webp', 'alt' => 'Sequência de enfeites para completar', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-07-280.webp', 'alt' => 'Animais do fundo do mar: grande e pequeno', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-08-280.webp', 'alt' => 'Ligue cada personagem do presépio à sombra', 'width' => 280, 'height' => 395],
                ['src' => '/img/miolo-09-280.webp', 'alt' => 'Dado das estrelas para recortar e montar', 'width' => 280, 'height' => 395],
            ],
        ]],
        ['type' => 'how', 'data' => [
            'title' => 'Simples assim',
            'steps' => [
                ['title' => 'Compre', 'text' => 'Acesso na hora: área de membros + PDFs no e-mail'],
                ['title' => 'Imprima', 'text' => 'Em casa, quantas vezes quiser'],
                ['title' => 'Brinque', 'text' => 'Todo mundo junto'],
            ],
        ]],
        ['type' => 'bump', 'data' => [
            'enabled' => 'sim',
            'eyebrow' => 'Só no checkout',
            'title' => 'Oficina de Natal',
            'price_text' => '+ R$ 5,00',
            'tags' => 'máscaras · placas · bonecos · 20 atividades',
            'image' => '/img/capa-oficina-de-natal-300.webp',
            'text' => 'Marque a caixinha na hora de pagar.',
        ]],
        // Fotos reais (regra 7 do CLAUDE.md: nada de depoimentos inventados)
        ['type' => 'proofs', 'data' => [
            'title' => 'Em sala de aula de verdade',
            'caption' => 'Atividades dos nossos kits aplicadas por uma professora de educação infantil.',
            'images' => [
                ['src' => '/img/provas/prova-1-480.webp', 'alt' => 'Criança faz uma folha de traçado pontilhado com lápis, acompanhada pela professora', 'width' => 480, 'height' => 520],
            ],
        ]],
        ['type' => 'pricing', 'data' => [
            'title' => 'Tudo isso por',
            'includes' => ['4 kits de Natal + 3 bônus (7 materiais, 142 páginas)', 'Imprima quantas vezes quiser', 'Acesso na hora: você recebe no e-mail o link da área de membros e os links para baixar os PDFs.'],
            'cta' => 'Quero o Natal completo',
            'note' => 'Pagamento único · Pix ou cartão',
            'countdown_label' => 'Só até o Natal',
        ]],
        ['type' => 'guarantee', 'data' => [
            'title' => 'Garantia de 7 dias',
            'text' => 'Não gostou? Devolvemos 100% pela Kiwify. Sem perguntas.',
        ]],
        ['type' => 'faq', 'data' => [
            'title' => 'Dúvidas rápidas',
            'items' => [
                ['q' => 'É produto físico?', 'a' => 'Não. São PDFs para imprimir. Logo após o pagamento você recebe no e-mail o acesso à área de membros e os links para baixar todos os kits.'],
                ['q' => 'Para qual idade?', 'a' => '3 a 6 anos. Os menores brincam com ajuda de um adulto.'],
                ['q' => 'Preciso de impressora colorida?', 'a' => 'Não. Em preto e branco fica ótimo: a criança pinta.'],
                ['q' => 'Posso imprimir mais de uma vez?', 'a' => 'Sim, quantas vezes quiser, para usar em casa.'],
                ['q' => 'E a Oficina de Natal?', 'a' => 'É opcional: aparece no checkout por + R$ 5,00 (ou 2x de R$ 2,63). Sem ela, você recebe os 7 kits normalmente.'],
                ['q' => 'E se eu não gostar?', 'a' => '7 dias de garantia. Pede o reembolso pela Kiwify e pronto.'],
            ],
        ]],
        // Popup do brinde (fora do fluxo da página: sort alto, aparece como modal).
        ['type' => 'popup', 'data' => [
            'enabled' => 'sim',
            'title' => 'Leve uma atividade de Natal grátis',
            'text' => 'Deixe seu WhatsApp e baixe agora uma atividade do kit para imprimir hoje com seu pequeno.',
            'cta' => 'Quero meu presente',
            'consent_text' => 'Aceito receber mensagens e ofertas do Pátio de Papel pelo WhatsApp. Posso sair a qualquer momento respondendo SAIR.',
            'success_title' => 'Seu presente está pronto!',
            'success_text' => 'Toque no botão para baixar o PDF. Boa diversão!',
            'download_label' => 'Baixar meu PDF',
        ]],
    ],

    // Rascunho: confirmar se bate com o PDF real.
    'days' => [
        ['day' => 1, 'title' => 'Pinte a estrela de Natal', 'skill' => 'Cores', 'learns' => 'Reconhece as cores primárias e treina pintar dentro do contorno.'],
        ['day' => 2, 'title' => 'Ligue os pontos da árvore', 'skill' => 'Contagem', 'learns' => 'Segue a sequência de 1 a 10 e descobre o desenho escondido.'],
        ['day' => 3, 'title' => 'Labirinto do Papai Noel', 'skill' => 'Raciocínio', 'learns' => 'Planeja o caminho com o dedo antes de traçar com o lápis.'],
        ['day' => 4, 'title' => 'Recorte os enfeites', 'skill' => 'Motora fina', 'learns' => 'Usa a tesoura sem ponta em linhas retas e curvas.'],
        ['day' => 5, 'title' => 'Encontre as diferenças', 'skill' => 'Atenção', 'learns' => 'Compara duas cenas e treina a observação de detalhes.'],
        ['day' => 6, 'title' => 'Conte os presentes', 'skill' => 'Números', 'learns' => 'Associa a quantidade de presentes ao número certo.'],
        ['day' => 7, 'title' => 'Trace a letra N de Natal', 'skill' => 'Pré-escrita', 'learns' => 'Faz traçados guiados e conhece a primeira letra de Natal.'],
        ['day' => 8, 'title' => 'As renas das emoções', 'skill' => 'Emoções', 'learns' => 'Dá nome ao que sente: alegria, tristeza, raiva e surpresa.'],
        ['day' => 9, 'title' => 'Cada um com sua sombra', 'skill' => 'Percepção visual', 'learns' => 'Liga cada objeto de Natal à sombra correspondente.'],
        ['day' => 10, 'title' => 'Monte o boneco de neve', 'skill' => 'Formas', 'learns' => 'Reconhece o círculo e monta o boneco do menor ao maior.'],
        ['day' => 11, 'title' => 'Complete a sequência', 'skill' => 'Lógica', 'learns' => 'Descobre o padrão dos enfeites e continua a sequência.'],
        ['day' => 12, 'title' => 'Cartão para quem eu amo', 'skill' => 'Afeto', 'learns' => 'Cria um cartão e pensa em como fazer alguém feliz.'],
        ['day' => 13, 'title' => 'Grande, médio e pequeno', 'skill' => 'Comparação', 'learns' => 'Ordena sinos e árvores por tamanho.'],
        ['day' => 14, 'title' => 'Biscoitos de formas', 'skill' => 'Geometria', 'learns' => 'Identifica quadrado, triângulo, círculo e estrela.'],
        ['day' => 15, 'title' => 'Caça às cores da guirlanda', 'skill' => 'Classificação', 'learns' => 'Separa os enfeites por cor e conta quantos tem de cada.'],
        ['day' => 16, 'title' => 'Desenhe o que eu disser', 'skill' => 'Escuta', 'learns' => 'Ouve instruções simples e desenha passo a passo.'],
        ['day' => 17, 'title' => 'Dobradura de meia de Natal', 'skill' => 'Motora fina', 'learns' => 'Dobra, cola e segue a ordem das etapas.'],
        ['day' => 18, 'title' => 'Ache o par das luvas', 'skill' => 'Memória', 'learns' => 'Encontra os pares iguais e treina a memória visual.'],
        ['day' => 19, 'title' => 'Minha cartinha de Natal', 'skill' => 'Imaginação', 'learns' => 'Desenha ou dita o pedido e conta a sua história.'],
        ['day' => 20, 'title' => 'Diploma de ajudante do Noel', 'skill' => 'Autoestima', 'learns' => 'Celebra tudo o que fez nos 20 dias e ganha o diploma.'],
    ],
];
