<?php
declare(strict_types=1);

/**
 * Rede de segurança dos leads.
 *
 * O lead e gravado aqui ANTES de qualquer tentativa de integracao. Se o CRM
 * cair, o contato continua no banco e a rotina de reenvio (reenviar.php) o
 * empurra depois. Nao existe tela de leads no painel, por decisao da spec.
 *
 * Depende de db() e agora(), definidas em lib/db.php (frente 1). Este arquivo
 * nao carrega a lib: quem carrega e o ponto de entrada.
 */

require_once __DIR__ . '/crm.php';

/**
 * Campos de conteudo do lead.
 *
 * Nao segue mais a ordem do schema.sql: prazo entrou depois, no meio dos
 * campos originais, e aqui nesta lista ele ficou entre cidade e mensagem,
 * enquanto o schema.sql o colocou depois de mensagem. O INSERT em
 * lead_gravar() e por nome de coluna, entao a ordem aqui e so a ordem em que
 * os valores sao montados e nao precisa bater com a ordem do CREATE TABLE.
 */
const LEAD_CAMPOS = [
    'nome', 'whatsapp', 'busca', 'modelo', 'cidade', 'prazo', 'metragem', 'garagem', 'mensagem',
    'pagina', 'referrer',
    'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
];

/**
 * Opcoes fechadas dos dois campos que entraram em outubro de 2026. O
 * formulario imprime estas listas e o enviar.php so aceita valor delas.
 */
const FORM_METRAGENS = ['De 36 a 60 m²', 'De 60 a 80 m²', 'Acima de 80 m²'];
const FORM_GARAGENS  = ['Com garagem', 'Sem garagem'];

/** DDDs que existem no Brasil (Anatel). */
const LEAD_DDDS = ['11', '12', '13', '14', '15', '16', '17', '18', '19', '21', '22', '24', '27', '28', '31', '32', '33', '34', '35', '37', '38', '41', '42', '43', '44', '45', '46', '47', '48', '49', '51', '53', '54', '55', '61', '62', '63', '64', '65', '66', '67', '68', '69', '71', '73', '74', '75', '77', '79', '81', '82', '83', '84', '85', '86', '87', '88', '89', '91', '92', '93', '94', '95', '96', '97', '98', '99'];

/**
 * Celular do formulario em 11 digitos, ou null quando nao pode ser um
 * WhatsApp brasileiro: DDD que nao existe, numero que nao comeca com 9,
 * tamanho errado ou digito repetido. O 55 do pais na frente e retirado.
 * Nao confirma que o numero existe: so pega o que foi digitado errado.
 * Mesma regra de CastelloFormulario.whatsappDigitos, no js/formulario.js.
 */
function lead_whatsapp_digitos(string $bruto): ?string
{
    $d = preg_replace('/\D+/', '', $bruto) ?? '';
    if ((strlen($d) === 12 || strlen($d) === 13) && str_starts_with($d, '55')) {
        $d = substr($d, 2);
    }
    if (strlen($d) !== 11 || !in_array(substr($d, 0, 2), LEAD_DDDS, true) || $d[2] !== '9') {
        return null;
    }
    if (preg_match('/^\d\d(\d)\1+$/', $d)) {
        return null;
    }

    return $d;
}

/** 11 digitos no formato do site: (48) 99824-4494. */
function lead_whatsapp_formatar(string $digitos): string
{
    return '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 5) . '-' . substr($digitos, 7);
}

/**
 * Paises do seletor ao lado do WhatsApp, codigo => nome. O Brasil e o padrao;
 * "outro" deixa a pessoa digitar o numero ja com o codigo do pais.
 */
const LEAD_PAISES = [
    '55' => 'Brasil',
    '54' => 'Argentina',
    '598' => 'Uruguai',
    '595' => 'Paraguai',
    '56' => 'Chile',
    '591' => 'Bolívia',
    '51' => 'Peru',
    '57' => 'Colômbia',
    '1' => 'Estados Unidos e Canadá',
    '351' => 'Portugal',
    '34' => 'Espanha',
    '39' => 'Itália',
    '49' => 'Alemanha',
    '33' => 'França',
    '44' => 'Reino Unido',
    '41' => 'Suíça',
    '31' => 'Holanda',
    '81' => 'Japão',
    'outro' => 'Outro país',
];

/**
 * WhatsApp como vai para o banco, o e-mail e o CRM, ou null quando nao pode
 * ser um numero valido. Brasil: (41) 99973-7123, pela regra de
 * lead_whatsapp_digitos(). Fora: +351 912345678, de 8 a 15 digitos no total
 * (o maximo do padrao internacional). Mesma regra de
 * CastelloFormulario.whatsappNormalizar, no js/formulario.js.
 */
function lead_whatsapp_normalizar(string $bruto, string $pais = '55'): ?string
{
    if ($pais === '' || $pais === '55') {
        $d = lead_whatsapp_digitos($bruto);
        return $d === null ? null : lead_whatsapp_formatar($d);
    }

    $d = preg_replace('/\D+/', '', $bruto) ?? '';
    if ($pais === 'outro') {
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        }
        if (str_starts_with($d, '55')) {
            return lead_whatsapp_normalizar($d, '55');
        }
        if (strlen($d) < 8 || strlen($d) > 15) {
            return null;
        }
        return '+' . $d;
    }

    if (!array_key_exists($pais, LEAD_PAISES)) {
        return null;
    }
    /* quem digita o codigo do pais de novo, ou o 0 de discagem local */
    if (str_starts_with($d, $pais) && strlen($d) > strlen($pais) + 7) {
        $d = substr($d, strlen($pais));
    }
    if ($pais !== '39' && str_starts_with($d, '0')) {
        $d = ltrim($d, '0');
    }
    $total = strlen($pais) + strlen($d);
    if (strlen($d) < 6 || $total < 8 || $total > 15 || preg_match('/^(\d)\1+$/', $d)) {
        return null;
    }

    return '+' . $pais . ' ' . $d;
}

/** Depois de 5 tentativas malsucedidas o lead para de ser reenviado. */
const LEAD_TENTATIVAS_MAX = 5;

/**
 * Pausa entre um lead e outro no reenvio, para nao rajar a API do Agendor.
 *
 * O limite da conta e 4 requisicoes por segundo (ver docs/superpowers/specs/
 * 2026-09-10-castello-agendor-design.md, secao 2). leads_reenviar() processa
 * ate 20 leads por rodada, cada um com ate 3 chamadas ao CRM: sem pausa, isso
 * e uma rajada de ate 60 chamadas de uma vez. Mesmo principio e mesmo valor
 * do ferramentas/agendor-ler.php (AGENDOR_PAUSA_US), que ja pausa entre
 * chamadas pelo mesmo motivo.
 */
const LEAD_REENVIO_PAUSA_US = 300000;

/** Tamanho maximo guardado em crm_resposta, para nao inchar o banco. */
const LEAD_RESPOSTA_MAX = 2000;

/** Status aceitos pela coluna crm_status (CHECK do schema). */
const LEAD_STATUS = ['pendente', 'enviado', 'erro', 'desativado'];

/**
 * Grava o lead com status pendente e devolve o id.
 *
 * Campo ausente vira string vazia. Valores muito longos sao cortados, porque
 * o formulario e publico e o banco e a rede de segurança, nao um deposito.
 */
function lead_gravar(array $dados): int
{
    $valores = [];
    foreach (LEAD_CAMPOS as $campo) {
        $bruto = $dados[$campo] ?? '';
        $texto = is_scalar($bruto) ? trim((string) $bruto) : '';
        $limite = $campo === 'mensagem' ? 4000 : 500;
        $valores[$campo] = mb_substr($texto, 0, $limite);
    }
    $valores['criado_em'] = agora();

    $colunas = implode(', ', LEAD_CAMPOS);
    $marcas  = ':' . implode(', :', LEAD_CAMPOS);

    $st = db()->prepare(
        "INSERT INTO leads ({$colunas}, criado_em, crm_status, crm_tentativas)
         VALUES ({$marcas}, :criado_em, 'pendente', 0)"
    );
    $st->execute($valores);

    return (int) db()->lastInsertId();
}

/**
 * Registra o resultado de uma tentativa de envio ao CRM.
 *
 * Status fora da lista vira 'erro', para nunca esbarrar no CHECK do schema e
 * derrubar o enviar.php por causa de um valor inesperado.
 */
function lead_marcar(int $id, string $status, int $tentativas, ?string $resposta): void
{
    if (!in_array($status, LEAD_STATUS, true)) {
        $status = 'erro';
    }
    if ($resposta !== null) {
        $resposta = mb_substr(trim($resposta), 0, LEAD_RESPOSTA_MAX);
        if ($resposta === '') {
            $resposta = null;
        }
    }

    $st = db()->prepare(
        'UPDATE leads
            SET crm_status = :status,
                crm_tentativas = :tentativas,
                crm_ultima_tentativa = :quando,
                crm_resposta = :resposta
          WHERE id = :id'
    );
    $st->execute([
        ':status'     => $status,
        ':tentativas' => max(0, $tentativas),
        ':quando'     => agora(),
        ':resposta'   => $resposta,
        ':id'         => $id,
    ]);
}

/**
 * Guarda o id da pessoa no CRM.
 *
 * Existe para o reenvio nao criar pessoa duplicada quando a primeira tentativa
 * conseguiu criar a pessoa e morreu antes de criar o negocio. Nao mexe em
 * status nem em tentativas: e so a memoria de meio caminho.
 */
function lead_marcar_pessoa(int $id, int $pessoaId): void
{
    if ($pessoaId <= 0) {
        return;
    }
    $st = db()->prepare('UPDATE leads SET crm_pessoa_id = :pessoa WHERE id = :id');
    $st->execute([':pessoa' => $pessoaId, ':id' => $id]);
}

/**
 * Leads que ainda precisam subir para o CRM, mais antigos primeiro.
 *
 * Entram os status pendente, erro e desativado. O desativado entra porque um
 * lead que chegou com o conector desligado precisa subir quando ele for ligado.
 * Sai da fila quem ja foi entregue e quem estourou LEAD_TENTATIVAS_MAX.
 */
function leads_pendentes(int $limite = 20): array
{
    $limite = max(1, min(200, $limite));

    $st = db()->prepare(
        "SELECT * FROM leads
          WHERE crm_status IN ('pendente','erro','desativado')
            AND crm_tentativas < :maximo
          ORDER BY criado_em ASC, id ASC
          LIMIT :limite"
    );
    $st->bindValue(':maximo', LEAD_TENTATIVAS_MAX, PDO::PARAM_INT);
    $st->bindValue(':limite', $limite, PDO::PARAM_INT);
    $st->execute();

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Tenta subir a fila de pendentes.
 *
 * Sai na hora quando o conector esta desligado, para nao gastar tentativa dos
 * leads que so estao esperando o CRM ser configurado.
 *
 * Pausa LEAD_REENVIO_PAUSA_US entre um lead e outro (nao entre as chamadas de
 * um mesmo lead, que ja sao no maximo 3 e correm dentro do orcamento de
 * lib/crm.php), para uma rodada de reenvio nao rajar a API acima do limite de
 * 4 req/s. E o cenario que mais importa: quando o CRM e ligado pela primeira
 * vez com uma fila de leads acumulados enquanto estava desligado.
 *
 * @return array{tentados: int, enviados: int, falhas: int}
 */
function leads_reenviar(): array
{
    $resumo = ['tentados' => 0, 'enviados' => 0, 'falhas' => 0];

    if ((string) config_ler('crm_ativo', '0') !== '1') {
        return $resumo;
    }

    $primeiro = true;
    foreach (leads_pendentes(20) as $lead) {
        if (!$primeiro) {
            usleep(LEAD_REENVIO_PAUSA_US);
        }
        $primeiro = false;

        $resumo['tentados']++;
        $resultado = crm_enviar($lead);
        if (!empty($resultado['pessoa_id'])) {
            lead_marcar_pessoa((int) $lead['id'], (int) $resultado['pessoa_id']);
        }
        $tentativasAtuais = (int) ($lead['crm_tentativas'] ?? 0);

        if (!empty($resultado['ok'])) {
            lead_marcar((int) $lead['id'], 'enviado', $tentativasAtuais + 1, (string) $resultado['resposta']);
            $resumo['enviados']++;
            continue;
        }

        /*
         * crm_limite (HTTP 429) e culpa nossa: fomos rapidos demais para a
         * API, nao o lead que esta errado. Nao pode consumir uma das cinco
         * tentativas, senao o proprio ritmo do reenvio empurraria leads bons
         * para fora da fila. crm_tempo e crm_conexao continuam contando como
         * sempre contaram: sao falhas de transporte de verdade, e o teto de
         * tentativas existe para nao deixar a fila crescer para sempre.
         */
        $tentativas = ($resultado['erro'] ?? '') === 'crm_limite' ? $tentativasAtuais : $tentativasAtuais + 1;

        $motivo = trim((string) ($resultado['erro'] ?? '') . ' ' . (string) ($resultado['resposta'] ?? ''));
        lead_marcar((int) $lead['id'], 'erro', $tentativas, $motivo !== '' ? $motivo : null);
        $resumo['falhas']++;
    }

    return $resumo;
}
