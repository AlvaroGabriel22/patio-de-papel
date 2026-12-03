-- Popup do brinde: bancos que já têm a oferta ganham o bloco (bancos novos recebem pelo seed).
INSERT INTO offer_blocks (offer_id, type, json, sort)
SELECT o.id, 'popup', JSON_OBJECT(
    'enabled', 'sim',
    'title', 'Leve uma atividade de Natal grátis',
    'text', 'Deixe seu WhatsApp e baixe agora uma atividade do kit para imprimir hoje com seu pequeno.',
    'cta', 'Quero meu presente',
    'consent_text', 'Aceito receber mensagens e ofertas do Pátio de Papel pelo WhatsApp. Posso sair a qualquer momento respondendo SAIR.',
    'success_title', 'Seu presente está pronto!',
    'success_text', 'Toque no botão para baixar o PDF. Boa diversão!',
    'download_label', 'Baixar meu PDF'
  ), 900
  FROM offers o
 WHERE NOT EXISTS (SELECT 1 FROM offer_blocks b WHERE b.offer_id = o.id AND b.type = 'popup');
