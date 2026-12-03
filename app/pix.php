<?php
declare(strict_types=1);

/* ================================================================
 * PIX ESTÁTICO (BR Code "copia e cola" com valor)
 * Padrão EMV do Banco Central. Não depende de banco ou API:
 * o dinheiro cai direto na chave Pix configurada no painel.
 * ================================================================ */
function pix_tlv(string $id, string $valor): string
{
    return $id . str_pad((string)strlen($valor), 2, '0', STR_PAD_LEFT) . $valor;
}

function pix_crc16(string $payload): string
{
    $crc = 0xFFFF;
    $len = strlen($payload);
    for ($i = 0; $i < $len; $i++) {
        $crc ^= ord($payload[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

/** Normaliza a chave conforme o tipo (cpf, cnpj, email, telefone, aleatoria). */
function pix_chave_normalizada(string $tipo, string $chave): string
{
    $chave = trim($chave);
    switch ($tipo) {
        case 'cpf':
        case 'cnpj':
            return digitos($chave);
        case 'telefone':
            $d = digitos($chave);
            if (str_starts_with($d, '55') && strlen($d) >= 12) return '+' . $d;
            return '+55' . $d;
        case 'email':
            return strtolower($chave);
        default:
            return $chave;
    }
}

function pix_brcode(string $chave, string $recebedor, string $cidade, float $valor, string $txid = '***'): string
{
    $recebedor = mb_strtoupper(substr(ascii($recebedor), 0, 25));
    $cidade    = mb_strtoupper(substr(ascii($cidade), 0, 15));
    $txid      = substr(preg_replace('/[^A-Za-z0-9]/', '', $txid) ?: '***', 0, 25);

    $conta = pix_tlv('00', 'br.gov.bcb.pix') . pix_tlv('01', $chave);

    $payload = pix_tlv('00', '01')
        . pix_tlv('26', $conta)
        . pix_tlv('52', '0000')
        . pix_tlv('53', '986')
        . ($valor > 0 ? pix_tlv('54', number_format($valor, 2, '.', '')) : '')
        . pix_tlv('58', 'BR')
        . pix_tlv('59', $recebedor !== '' ? $recebedor : 'RECEBEDOR')
        . pix_tlv('60', $cidade !== '' ? $cidade : 'CIDADE')
        . pix_tlv('62', pix_tlv('05', $txid))
        . '6304';

    return $payload . pix_crc16($payload);
}

/** Chave Pix formatada para mostrar ao atleta. */
function pix_chave_exibir(): string
{
    $tipo = setting('pix_tipo');
    $k = setting('pix_chave');
    return match ($tipo) {
        'telefone' => fone_fmt(preg_replace('/^55(?=\d{10,11}$)/', '', digitos($k)) ?? $k),
        'cpf' => cpf_fmt($k),
        default => $k,
    };
}

function pix_configurado(): bool
{
    return setting('pix_chave') !== '';
}

/** Copia-e-cola com o valor total do pedido. */
function pix_para_pedido(array $pedido): string
{
    $chave = pix_chave_normalizada(setting('pix_tipo', 'cpf'), setting('pix_chave'));
    return pix_brcode($chave, PIX_NOME_QR, setting('pix_cidade'), (float)$pedido['valor_final'], 'PED' . str_pad((string)$pedido['id'], 6, '0', STR_PAD_LEFT));
}

/** Gera o copia-e-cola estático para uma inscrição. */
function pix_para_inscricao(array $insc): string
{
    $chave = pix_chave_normalizada(setting('pix_tipo', 'cpf'), setting('pix_chave'));
    $txid  = 'INSC' . str_pad((string)$insc['id'], 6, '0', STR_PAD_LEFT);
    return pix_brcode($chave, PIX_NOME_QR, setting('pix_cidade'), (float)$insc['valor_final'], $txid);
}

/* ================================================================
 * Pagamento: sempre Pix direto na conta da paróquia + comprovante.
 * ================================================================ */
/* O Pix é sempre recebido em nome da paróquia: nenhum nome de pessoa aparece no sistema. */
const PIX_DESTINATARIO = 'Paróquia Nossa Senhora da Boa Viagem';
const PIX_NOME_QR = 'PAROQUIA N S BOA VIAGEM';

function pix_destinatario(): string { return PIX_DESTINATARIO; }

function gateway(): string
{
    return 'manual';
}

function gateway_nome(?string $metodo): string
{
    return [
        'pix_manual' => 'Pix + comprovante', 'cupom' => 'Cupom 100%', 'gratuita' => 'Gratuita', 'manual_admin' => 'Baixa manual',
        'dinheiro' => 'Dinheiro (em mãos)', 'cortesia' => 'Cortesia', 'pix_gestao' => 'Pix (lançado pela gestão)',
        'pix_efi' => 'Pix (automático)', 'pix_mp' => 'Pix (automático)',
    ][$metodo ?? ''] ?? ($metodo ?: '—');
}
