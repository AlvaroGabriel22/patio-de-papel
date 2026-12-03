<?php
declare(strict_types=1);

namespace KitNatal\WhatsApp;

use KitNatal\Content\BlockSchema;
use PDO;

/** Configuração da recaptação pelo WhatsApp (linha única em whatsapp_settings). */
final class Settings
{
    /** Regra do produto: a recaptação nunca sai logo depois do abandono. */
    public const MIN_DELAY_HOURS = 12;

    /** Rodapé fixo de toda mensagem. Não é editável: o "sair da lista" não pode ser removido. */
    public const OPTOUT_LINE = 'Para não receber mais mensagens, responda SAIR.';
    public const LINK_LINE = 'Se quiser voltar para o kit completo: {link}';

    public const DEFAULTS = [
        'enabled' => false,
        'delay_min_hours' => 24,
        'delay_max_hours' => 48,
        'max_age_days' => 10,
        'window_start_hour' => 9,
        'window_end_hour' => 20,
        'daily_limit' => 40,
        'interval_min_seconds' => 25,
        'interval_max_seconds' => 75,
        'gift_media_id' => null,
        'site_url' => '',
        'persona_prompt' => <<<'TXT'
            Você escreve em nome da Pátio de Papel, uma pequena marca brasileira de atividades impressas para crianças.
            Tom: acolhedor, simples e caloroso, como uma conversa entre mães e pais. Nada de linguagem de vendedor ou pressão.

            Escreva UMA mensagem curta de WhatsApp (2 a 4 frases, até 400 caracteres) para a pessoa descrita em "situacao" nos fatos. Ela ainda não comprou o kit.
            - Cumprimente pelo primeiro nome.
            - Diga que está mandando de presente uma atividade de Natal em PDF para imprimir e fazer com a criança (o arquivo vai logo depois da mensagem).
              Se a situação disser que ela já baixou o presente no site, diga que está deixando o arquivo também aqui no WhatsApp para ficar fácil de achar.
            - Pode lembrar com leveza que o kit completo continua disponível.

            Regras:
            - Não invente preços, descontos, prazos, depoimentos ou números.
            - Não diga que a oferta está acabando.
            - Não inclua links (o link é adicionado depois).
            - No máximo 1 emoji.
            - Escreva só a mensagem, sem aspas nem explicações.
            TXT,
        'fallback_template' => 'Oi, {nome}! Aqui é da Pátio de Papel. Estou deixando aqui no seu WhatsApp, de presente, uma atividade de Natal para imprimir e fazer com seu pequeno. Se quiser as outras atividades do {produto}, o link está logo abaixo.',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function get(): array
    {
        $row = $this->pdo->query('SELECT * FROM whatsapp_settings WHERE id = 1')->fetch();
        if (!$row) {
            $d = self::DEFAULTS;
            $siteUrl = (string) \KitNatal\Env::get('PUBLIC_SITE_URL', '');
            $this->pdo->prepare(
                'INSERT IGNORE INTO whatsapp_settings (id, enabled, delay_min_hours, delay_max_hours, max_age_days, window_start_hour, window_end_hour,
                   daily_limit, interval_min_seconds, interval_max_seconds, gift_media_id, site_url, persona_prompt, fallback_template)
                 VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)'
            )->execute([
                0, $d['delay_min_hours'], $d['delay_max_hours'], $d['max_age_days'], $d['window_start_hour'], $d['window_end_hour'],
                $d['daily_limit'], $d['interval_min_seconds'], $d['interval_max_seconds'], $siteUrl, $d['persona_prompt'], $d['fallback_template'],
            ]);
            $row = $this->pdo->query('SELECT * FROM whatsapp_settings WHERE id = 1')->fetch();
        }
        return self::present($row);
    }

    /** @param array<string,mixed> $row */
    private static function present(array $row): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $_) {
            $v = $row[$k];
            $out[$k] = match (true) {
                $k === 'enabled' => (bool) (int) $v,
                $k === 'gift_media_id' => $v !== null ? (int) $v : null,
                in_array($k, ['site_url', 'persona_prompt', 'fallback_template'], true) => (string) $v,
                default => (int) $v,
            };
        }
        $out['token_configured'] = $row['connector_token_hash'] !== null;
        $out['token_created_at'] = $row['connector_token_created_at'] ? gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($row['connector_token_created_at'] . ' UTC')) : null;
        return $out;
    }

    /**
     * Valida e grava. @param array<string,mixed> $in
     * @return array{0:array<string,mixed>|null,1:array<string,string>} [configuração gravada, erros]
     */
    public function update(array $in): array
    {
        $errors = [];
        $int = static function (string $k, int $min, int $max, string $msg) use ($in, &$errors): int {
            $v = filter_var($in[$k] ?? null, FILTER_VALIDATE_INT);
            if ($v === false || $v < $min || $v > $max) {
                $errors[$k] = $msg;
                return $min;
            }
            return $v;
        };
        $c = [
            'enabled' => (bool) ($in['enabled'] ?? false),
            'delay_min_hours' => $int('delay_min_hours', self::MIN_DELAY_HOURS, 720, 'Entre ' . self::MIN_DELAY_HOURS . ' e 720 horas (nunca logo depois do abandono).'),
            'delay_max_hours' => $int('delay_max_hours', self::MIN_DELAY_HOURS, 720, 'Entre ' . self::MIN_DELAY_HOURS . ' e 720 horas.'),
            'max_age_days' => $int('max_age_days', 1, 60, 'Entre 1 e 60 dias.'),
            'window_start_hour' => $int('window_start_hour', 0, 23, 'Hora entre 0 e 23.'),
            'window_end_hour' => $int('window_end_hour', 1, 24, 'Hora entre 1 e 24.'),
            'daily_limit' => $int('daily_limit', 1, 300, 'Entre 1 e 300 por dia.'),
            'interval_min_seconds' => $int('interval_min_seconds', 10, 600, 'Entre 10 e 600 segundos.'),
            'interval_max_seconds' => $int('interval_max_seconds', 10, 1800, 'Entre 10 e 1800 segundos.'),
            'gift_media_id' => null,
            'site_url' => trim((string) ($in['site_url'] ?? '')),
            'persona_prompt' => BlockSchema::cleanText((string) ($in['persona_prompt'] ?? ''), true),
            'fallback_template' => BlockSchema::cleanText((string) ($in['fallback_template'] ?? ''), true),
        ];
        if (!isset($errors['delay_max_hours']) && $c['delay_max_hours'] < $c['delay_min_hours']) {
            $errors['delay_max_hours'] = 'Precisa ser maior ou igual ao prazo mínimo.';
        }
        if ($c['delay_max_hours'] > $c['max_age_days'] * 24 && !isset($errors['max_age_days'])) {
            $errors['max_age_days'] = 'Precisa ser maior que o prazo máximo de envio.';
        }
        if (!isset($errors['window_end_hour']) && $c['window_end_hour'] <= $c['window_start_hour']) {
            $errors['window_end_hour'] = 'O fim precisa ser depois do início.';
        }
        if (!isset($errors['interval_max_seconds']) && $c['interval_max_seconds'] < $c['interval_min_seconds']) {
            $errors['interval_max_seconds'] = 'Precisa ser maior ou igual à pausa mínima.';
        }
        if ($c['site_url'] !== '') {
            $p = parse_url($c['site_url']);
            if (strlen($c['site_url']) > 500 || !is_array($p) || !in_array($p['scheme'] ?? '', ['https', 'http'], true) || empty($p['host'])) {
                $errors['site_url'] = 'Informe o endereço completo do site, ex.: https://patiodepapel.com.br';
            }
        }
        if (mb_strlen($c['persona_prompt']) < 30 || mb_strlen($c['persona_prompt']) > 4000) {
            $errors['persona_prompt'] = 'Escreva as instruções da persona (30 a 4000 caracteres).';
        }
        if (mb_strlen($c['fallback_template']) < 20 || mb_strlen($c['fallback_template']) > 600) {
            $errors['fallback_template'] = 'Entre 20 e 600 caracteres.';
        } elseif (preg_match('#https?://|www\.#i', $c['fallback_template'])) {
            $errors['fallback_template'] = 'Não coloque links aqui: o link do site é adicionado automaticamente.';
        }

        $gift = $in['gift_media_id'] ?? null;
        if ($gift !== null && $gift !== '') {
            $stmt = $this->pdo->prepare("SELECT id FROM media WHERE id = ? AND mime = 'application/pdf'");
            $stmt->execute([(int) $gift]);
            $id = $stmt->fetchColumn();
            if ($id === false) {
                $errors['gift_media_id'] = 'Escolha um PDF enviado na aba Mídia.';
            } else {
                $c['gift_media_id'] = (int) $id;
            }
        }
        if ($c['enabled']) {
            if ($c['gift_media_id'] === null && !isset($errors['gift_media_id'])) {
                $errors['gift_media_id'] = 'Para ligar a recaptação, escolha o PDF de brinde.';
            }
            if ($c['site_url'] === '' && !isset($errors['site_url'])) {
                $errors['site_url'] = 'Para ligar a recaptação, informe o link do site.';
            }
        }
        if ($errors) {
            return [null, $errors];
        }

        $this->get(); // garante a linha
        $this->pdo->prepare(
            'UPDATE whatsapp_settings SET enabled = ?, delay_min_hours = ?, delay_max_hours = ?, max_age_days = ?, window_start_hour = ?,
               window_end_hour = ?, daily_limit = ?, interval_min_seconds = ?, interval_max_seconds = ?, gift_media_id = ?, site_url = ?,
               persona_prompt = ?, fallback_template = ? WHERE id = 1'
        )->execute([
            $c['enabled'] ? 1 : 0, $c['delay_min_hours'], $c['delay_max_hours'], $c['max_age_days'], $c['window_start_hour'],
            $c['window_end_hour'], $c['daily_limit'], $c['interval_min_seconds'], $c['interval_max_seconds'], $c['gift_media_id'],
            $c['site_url'], $c['persona_prompt'], $c['fallback_template'],
        ]);
        return [$this->get(), []];
    }

    /** Gera um token novo para o conector. Devolve o token (mostrado uma única vez). */
    public function rotateToken(): string
    {
        $this->get();
        $token = 'wa_' . bin2hex(random_bytes(24));
        $this->pdo->prepare('UPDATE whatsapp_settings SET connector_token_hash = ?, connector_token_created_at = UTC_TIMESTAMP() WHERE id = 1')
            ->execute([hash('sha256', $token)]);
        return $token;
    }

    public function tokenMatches(string $token): bool
    {
        if (!preg_match('/^wa_[a-f0-9]{48}$/', $token)) {
            return false;
        }
        $hash = $this->pdo->query('SELECT connector_token_hash FROM whatsapp_settings WHERE id = 1')->fetchColumn();
        return is_string($hash) && hash_equals($hash, hash('sha256', $token));
    }

    /** Link do site com UTMs, para as vendas recuperadas aparecerem separadas na Kiwify. */
    public static function trackedLink(string $siteUrl): string
    {
        if ($siteUrl === '') {
            return '';
        }
        $sep = str_contains($siteUrl, '?') ? '&' : '?';
        return $siteUrl . $sep . 'utm_source=whatsapp&utm_medium=recuperacao&utm_campaign=natal';
    }

    /** Mensagem completa: texto (IA ou modelo) + link + rodapé de saída. */
    public static function envelope(string $siteUrl): string
    {
        return "{mensagem}\n\n" . str_replace('{link}', self::trackedLink($siteUrl), self::LINK_LINE) . "\n\n" . self::OPTOUT_LINE;
    }

    public static function renderFallback(string $template, string $firstName, string $product): string
    {
        return strtr($template, ['{nome}' => $firstName !== '' ? $firstName : 'tudo bem', '{produto}' => $product]);
    }

    public static function firstName(?string $name): string
    {
        $first = trim(explode(' ', trim((string) $name))[0] ?? '');
        $first = preg_replace('/[^\p{L}\'-]/u', '', $first) ?? '';
        return mb_convert_case(mb_substr($first, 0, 30), MB_CASE_TITLE);
    }
}
