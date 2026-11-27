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
        'title' => 'Kit Natal 20 Dias',
        'price_cents' => 1990,      // PLACEHOLDER
        'compare_cents' => 4700,    // PLACEHOLDER
        'discount_enabled' => 1,
        'checkout_url' => 'https://pay.kiwify.com.br/SEU-LINK-AQUI', // PLACEHOLDER
        'countdown_until' => '2026-12-25 02:59:59', // UTC = 24/12 23:59:59 em Brasília (PLACEHOLDER)
    ],

    'blocks' => [
        ['type' => 'hero', 'data' => [
            'eyebrow' => 'Para crianças de 3 a 6 anos',
            'headline' => '20 dias de Natal com uma atividade nova por dia',
            'highlight' => 'uma atividade nova por dia',
            'sub' => 'Imprima, entregue o giz de cera e veja seu filho contar, pintar, recortar e criar até a noite de Natal. Longe das telas.',
            'cta' => 'Quero o kit de Natal',
            'image' => null,
            'trust' => ['PDF para imprimir em casa', 'Acesso imediato no e-mail', 'Pagamento seguro pela Kiwify'],
        ]],
        ['type' => 'calendar', 'data' => [
            'title' => 'Abra as portinhas do calendário',
            'sub' => 'Toque em um dia para ver a atividade e o que a criança aprende com ela.',
        ]],
        ['type' => 'skills', 'data' => [
            'title' => 'O que seu filho desenvolve brincando',
            'items' => [
                ['icon' => 'hand', 'title' => 'Coordenação motora fina', 'text' => 'Pintar, traçar, recortar e colar preparam a mão para a escrita.'],
                ['icon' => 'numbers', 'title' => 'Números e contagem', 'text' => 'Contar presentes, enfeites e estrelas de 1 a 10.'],
                ['icon' => 'letters', 'title' => 'Letras e pré-escrita', 'text' => 'Traçados guiados e as primeiras letras do Natal.'],
                ['icon' => 'puzzle', 'title' => 'Raciocínio e atenção', 'text' => 'Labirintos, sombras, diferenças e sequências.'],
                ['icon' => 'heart', 'title' => 'Emoções e afeto', 'text' => 'Nomear sentimentos e fazer cartões para quem ama.'],
                ['icon' => 'palette', 'title' => 'Criatividade', 'text' => 'Desenho livre, cores e imaginação sem certo ou errado.'],
            ],
        ]],
        ['type' => 'how', 'data' => [
            'title' => 'Como funciona',
            'steps' => [
                ['title' => 'Compre e receba', 'text' => 'O PDF chega no seu e-mail logo depois do pagamento.'],
                ['title' => 'Imprima o dia', 'text' => 'Uma folha por dia, em qualquer impressora, colorida ou preto e branco.'],
                ['title' => 'Brinque junto', 'text' => 'Uns 15 minutos de mesa por dia e um momento só de vocês.'],
            ],
        ]],
        ['type' => 'gallery', 'data' => [
            'title' => 'Veja algumas páginas',
            'images' => [], // vazio = seção oculta. Preencher com as artes reais.
        ]],
        ['type' => 'bonus', 'data' => [
            'title' => 'Bônus de Natal',
            'items' => [
                ['title' => 'Cartinha para o Papai Noel', 'text' => 'Modelo para a criança desenhar ou ditar o pedido.'],
                ['title' => 'Calendário para pendurar', 'text' => 'Para marcar cada dia concluído com um adesivo ou desenho.'],
            ],
        ]],
        ['type' => 'testimonials', 'data' => [
            'title' => 'Quem já usou',
            'items' => [], // vazio = seção oculta (regra 7 do CLAUDE.md: não inventar depoimentos)
        ]],
        ['type' => 'pricing', 'data' => [
            'title' => 'Oferta de Natal',
            'includes' => [
                '20 atividades de Natal em PDF',
                'Uma atividade por dia, do dia 1 ao 20',
                'Bônus de Natal',
                'Imprima quantas vezes quiser em casa',
            ],
            'cta' => 'Garantir meu kit agora',
            'note' => 'Pagamento único. Sem mensalidade.',
            'countdown_label' => 'A oferta de Natal termina em',
        ]],
        ['type' => 'guarantee', 'data' => [
            'title' => 'Garantia de 7 dias',
            'text' => 'Se o kit não for o que você esperava, peça o reembolso em até 7 dias pela Kiwify e você recebe 100% do valor de volta. Sem perguntas.',
        ]],
        ['type' => 'faq', 'data' => [
            'title' => 'Perguntas frequentes',
            'items' => [
                ['q' => 'Recebo um produto físico?', 'a' => 'Não. O kit é um arquivo PDF que você recebe por e-mail e imprime em casa ou em uma gráfica.'],
                ['q' => 'Para qual idade é?', 'a' => 'Para crianças de 3 a 6 anos. As atividades têm níveis simples e podem ser feitas com ajuda de um adulto.'],
                ['q' => 'Preciso de impressora colorida?', 'a' => 'Não. As atividades foram feitas para ficar bonitas também em preto e branco, e a criança pinta.'],
                ['q' => 'Que materiais preciso?', 'a' => 'Papel A4, giz de cera ou lápis de cor, tesoura sem ponta e cola. Nada além do que costuma ter em casa.'],
                ['q' => 'Como recebo o acesso?', 'a' => 'Logo após a confirmação do pagamento, a Kiwify envia o link de download para o seu e-mail. No Pix, a confirmação costuma ser imediata.'],
                ['q' => 'E se eu não gostar?', 'a' => 'Você tem 7 dias de garantia. É só pedir o reembolso pela Kiwify.'],
            ],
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
