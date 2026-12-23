<?php
/**
 * Segreteria Campo — Plugin API handlers
 * Base path: /app/segreteriacampo/cf_api.php/segreteria-campo
 *
 * ENDPOINTS
 * ─────────────────────────────────────────────────────────────────────────────
 *
 * POST /segreteria-campo/telegram/webhook                          [PUBLIC]
 *   Telegram webhook receiver. Accepts update_id-deduplicated messages
 *   and edited_message events. Attachments are rejected with a reply.
 *   Verified via X-Telegram-Bot-Api-Secret-Token (if webhook_secret set).
 *   Config: var/segreteria-campo-telegram.json (bot_token, bot_name, webhook_secret)
 *   Writes to: worktable SC_WT_COMUNICAZIONI
 *
 * GET /segreteria-campo/organization-codes                         [PRIVATE]
 *   The organisations of the VOLONTARI PREACCREDITATI worktable, each with its
 *   numeric code (CamilaCode, see specs/api/totem).
 *   With ?code=12345678, any user: only the organisation with that code.
 *   Without code, administrators only: the whole list.
 *   GET /segreteria-campo/totem/organization-codes is the same endpoint under its
 *   old name.
 *
 * GET /segreteria-campo/radio/health                               [PUBLIC — Basic Auth]
 *   Health check for the radio integration. Verifies DB connectivity.
 *   Returns: {status, db, worktable, time}
 *   Auth: Basic Auth via var/segreteria-campo-radio.json (username, password)
 *
 * PUT /segreteria-campo/radio/messages                             [PUBLIC — Basic Auth]
 *   Upsert radio messages from the Sparviere dispatcher into SC_WT_COMUNICAZIONI.
 *   Deduplication key: Num. Messaggio + Canale origine = 'Radio' (no cross-channel conflicts).
 *   Update Type: 'message' on insert, 'edited_message' on update.
 *   Payload: {"messagesPayload": [{"id", "timestamp", "from", "to", "text"}, …]}
 *   Auth: Basic Auth via var/segreteria-campo-radio.json (username, password)
 *
 * GET /segreteria-campo/status                                     [PRIVATE]
 *   Simple liveness check. Returns: {status: "ok"}
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * NOTE: emoji and 4-byte UTF-8 chars are sanitized before DB insert (columns
 *       are utf8, not utf8mb4). Use sc_utf8_sanitize() on free-text fields.
 * ─────────────────────────────────────────────────────────────────────────────
 */

define('SC_WT_COMUNICAZIONI', 'Com. Digitali');

// Gestisce caratteri 4-byte (emoji, ecc.) — workaround per colonne utf8 (non utf8mb4)
// $replace='[emoji]' per sostituire, $replace='' per rimuovere
function sc_utf8_sanitize(?string $s, string $replace = '[emoji]'): ?string {
    if ($s === null) return null;
    return preg_replace('/[\x{10000}-\x{10FFFF}]/u', $replace, $s);
}

function sc_radio_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $file = rtrim(CAMILA_VAR_ROOTDIR, '/\\') . '/segreteria-campo-radio.json';
        $cfg  = is_file($file) ? (json_decode(file_get_contents($file), true) ?? []) : [];
    }
    return $cfg;
}

function sc_telegram_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $file = rtrim(CAMILA_VAR_ROOTDIR, '/\\') . '/segreteria-campo-telegram.json';
        $cfg  = is_file($file) ? (json_decode(file_get_contents($file), true) ?? []) : [];
    }
    return $cfg;
}

function sc_telegram_send(int $chatId, string $text): void {
    $token = sc_telegram_config()['bot_token'] ?? '';
    if ($token === '') return;
    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $ctx = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => 'Content-Type: application/json',
        'content' => json_encode(['chat_id' => $chatId, 'text' => $text]),
        'timeout' => 5,
    ]]);
    @file_get_contents($url, false, $ctx);
}

// Numeric codes of the organisations. The report template that prints them asks
// for the same context and digits (templates/it, component "numeric-code").
// Looking up one code is open to every user, since the totem and check-in pages
// need it; the whole list is for administrators.
$organizationCodes = function(array $params, ?array $body, array $path): array {
    global $_CAMILA;

    $code = isset($params['code']) ? trim((string) $params['code'][0]) : null;
    if ($code === null && ($_CAMILA['adm_user_group'] ?? '') !== CAMILA_ADM_USER_GROUP) {
        return ['__status' => 403, 'message' => 'The whole list is for administrators: ask for one code with ?code='];
    }

    $sql = <<<'SQL'
SELECT DISTINCT
    ${VOLONTARI PREACCREDITATI.ORGANIZZAZIONE}       AS organizzazione,
    ${VOLONTARI PREACCREDITATI.PROVINCIA}            AS provincia,
    ${VOLONTARI PREACCREDITATI.CODICE ORGANIZZAZIONE}  AS cod_org
FROM ${VOLONTARI PREACCREDITATI}
WHERE Id IS NOT NULL
SQL;

    $wt     = new CamilaWorkTable();
    $wt->db = $_CAMILA['db'];

    $result = $wt->startExecuteQuery($sql, true, ADODB_FETCH_ASSOC);
    if ($result === false) {
        return ['__status' => 500, 'message' => 'query failed', 'db_error' => $wt->db->ErrorMsg()];
    }
    // one row for each organisation
    $rows = [];
    while (!$result->EOF) {
        $org = (string) $result->fields['organizzazione'];
        if (trim($org) !== '' && !isset($rows[$org])) {
            $rows[$org] = [
                'organizzazione'        => $org,
                'provincia'             => $result->fields['provincia'],
                'codice-organizzazione' => $result->fields['cod_org'],
                'code'                  => CamilaCode::numeric($org, 'organization'),
            ];
        }
        $result->MoveNext();
    }
    $wt->endExecuteQuery();

    if ($code !== null) {
        $rows = array_filter($rows, function (array $row) use ($code): bool {
            return (string) $row['code'] === $code;
        });
    }

    return ['data' => array_values($rows)];
};

return [

    // -------------------------------------------------------------------------
    // PUBLIC: Telegram webhook receiver
    // POST /segreteria-campo/telegram/webhook
    // -------------------------------------------------------------------------
    'POST /telegram/webhook' => [
        'public'  => true,
        'handler' => function(array $params, ?array $body, array $path): array {
            global $_CAMILA;

            // The secret set with setWebhook, which Telegram sends back in this
            // header (specs/api/comms-ingest). It was documented but never
            // checked: anyone could post fake messages and make the bot write to
            // any chat. A wrong header gets the neutral answer and records nothing.
            $secret = (string) (sc_telegram_config()['webhook_secret'] ?? '');
            if ($secret !== ''
                && !hash_equals($secret, (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
                return ['ok' => true];
            }

            if (empty($body)) {
                return ['ok' => true];
            }

            if (isset($body['message'])) {
                $msg        = $body['message'];
                $updateType = 'message';
            } elseif (isset($body['edited_message'])) {
                $msg        = $body['edited_message'];
                $updateType = 'edited_message';
            } else {
                return ['ok' => true];
            }

            $from = $msg['from'] ?? [];
            $chat = $msg['chat'] ?? [];
            $loc  = $msg['location'] ?? null;

            $isAttachment = isset($msg['photo']) || isset($msg['document']) || isset($msg['voice'])
                         || isset($msg['video']) || isset($msg['audio']) || isset($msg['sticker'])
                         || isset($msg['animation']) || isset($msg['video_note']);
            if ($isAttachment) {
                sc_telegram_send((int) ($chat['id'] ?? 0),
                    "Grazie per il messaggio. Al momento non è possibile ricevere allegati tramite questo canale. Ti chiediamo di inviare solo messaggi di testo.");
                return ['ok' => true];
            }

            if (trim($msg['text'] ?? '') === '/start') {
                $name = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')) ?: 'utente';
                sc_telegram_send((int) ($chat['id'] ?? 0), "Benvenuto, {$name}!");
                return ['ok' => true];
            }

            $contentType = 'Testo';
            $fileId      = '';
            if (isset($msg['location'])) { $contentType = 'Posizione'; }

            $fields = [
                'Data/ora', 'Num. Messaggio', 'Chiamante', 'Chiamato',
                'Messaggio', 'Servizio', 'Necessaria risposta', 'Priorità',
                'Canale origine', 'Tipo Contenuto', 'Latitudine', 'Longitudine',
                'Note', 'Stato elaborazione',
                'Update Id', 'Message Id', 'Chat Id', 'User Id', 'Username',
                'Update Type', 'File Id', 'Received Date', 'Payload',
            ];
            $values = [
                isset($msg['date']) ? date('Y-m-d H:i:s', $msg['date']) : date('Y-m-d H:i:s'),
                (string) ($msg['message_id'] ?? ''),
                sc_utf8_sanitize(trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')), ''),
                sc_telegram_config()['bot_name'] ?? 'Bot Telegram',
                sc_utf8_sanitize($msg['text'] ?? ''),
                '', '', '',
                'Telegram',
                $contentType,
                $loc ? (string) $loc['latitude']  : null,
                $loc ? (string) $loc['longitude'] : null,
                '', '',
                (string) ($body['update_id'] ?? ''),
                (string) ($msg['message_id'] ?? ''),
                (string) ($chat['id']         ?? ''),
                (string) ($from['id']         ?? ''),
                sc_utf8_sanitize($from['username'] ?? ($from['first_name'] ?? ''), ''),
                $updateType,
                $fileId,
                date('Y-m-d H:i:s'),
                sc_utf8_sanitize(json_encode($body, JSON_UNESCAPED_UNICODE)),
            ];

            $wt     = new CamilaWorkTable();
            $wt->db = $_CAMILA['db'];

            $logFile = rtrim(CAMILA_LOG_DIR, '/\\') . '/telegram-webhook.log';
            $log     = function(string $msg) use ($logFile): void {
                file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL, FILE_APPEND);
            };

            $updateId = (string) ($body['update_id'] ?? '');
            $log("update_id={$updateId} wt=" . SC_WT_COMUNICAZIONI . " lang=" . (defined('CAMILA_LANG') ? CAMILA_LANG : 'UNDEFINED'));

            if ($updateId !== '' && $wt->getWorktableRecordIdByKeyColumn(SC_WT_COMUNICAZIONI, 'Update Id', $updateId) !== '') {
                $log("duplicate, skip");
                return ['ok' => true];
            }

            $result = $wt->insertRow(SC_WT_COMUNICAZIONI, defined('CAMILA_LANG') ? CAMILA_LANG : 'it', $fields, $values, 'telegram-bot');
            $log("insertRow result=" . ($result === false ? 'FALSE err=' . $wt->db->ErrorMsg() : 'OK'));

            $recordId = $updateId !== ''
                ? $wt->getWorktableRecordIdByKeyColumn(SC_WT_COMUNICAZIONI, 'Update Id', $updateId)
                : '';
            $log("recordId={$recordId}");

            $token = sc_telegram_config()['bot_token'] ?? '';
            $log("token=" . ($token !== '' ? 'SET' : 'EMPTY') . " recordId={$recordId} chatId=" . ($chat['id'] ?? 'n/a'));
            if ($recordId !== '' && isset($chat['id'])) {
                sc_telegram_send((int) $chat['id'],
                    "Messaggio ricevuto e registrato (ID: {$recordId}). Grazie.");
            }

            return ['ok' => true];
        },
    ],

    // -------------------------------------------------------------------------
    // PRIVATE: numeric codes by organisation
    // GET /segreteria-campo/organization-codes
    // -------------------------------------------------------------------------
    'GET /organization-codes'       => $organizationCodes,
    'GET /totem/organization-codes' => $organizationCodes,

    // -------------------------------------------------------------------------
    // PUBLIC (own Basic Auth): Radio health check
    // GET /segreteria-campo/radio/health
    // -------------------------------------------------------------------------
    'GET /radio/health' => [
        'public'  => true,
        'handler' => function(array $params, ?array $body, array $path): array {
            global $_CAMILA;

            $authUser = $_SERVER['PHP_AUTH_USER'] ?? null;
            $authPw   = $_SERVER['PHP_AUTH_PW']   ?? null;

            if ($authUser === null) {
                return ['__status' => 401, 'status' => 'error', 'message' => 'Authentication required'];
            }
            $radioCfg = sc_radio_config();
            if ($authUser !== ($radioCfg['username'] ?? '') || $authPw !== ($radioCfg['password'] ?? '')) {
                return ['__status' => 403, 'status' => 'error', 'message' => 'Authentication failed'];
            }

            $dbOk = false;
            try {
                $rs   = $_CAMILA['db']->Execute('SELECT 1');
                $dbOk = $rs !== false;
            } catch (\Throwable $e) {}

            return [
                'status'    => $dbOk ? 'ok' : 'error',
                'db'        => $dbOk ? 'connected' : 'unreachable',
                'worktable' => SC_WT_COMUNICAZIONI,
                'time'      => date('c'),
            ];
        },
    ],

    // -------------------------------------------------------------------------
    // PUBLIC (own Basic Auth): Radio messages upsert (Sparviere dispatcher)
    // PUT /segreteria-campo/radio/messages
    // Payload: {"messagesPayload":[{"id","timestamp","from","to","text"},…]}
    // -------------------------------------------------------------------------
    'PUT /radio/messages' => [
        'public'  => true,
        'handler' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;

        $authUser = $_SERVER['PHP_AUTH_USER'] ?? null;
        $authPw   = $_SERVER['PHP_AUTH_PW']   ?? null;

        if ($authUser === null) {
            return ['__status' => 401, 'status' => 'error', 'message' => 'Authentication required'];
        }
        $radioCfg = sc_radio_config();
        if ($authUser !== ($radioCfg['username'] ?? '') || $authPw !== ($radioCfg['password'] ?? '')) {
            return ['__status' => 403, 'status' => 'error', 'message' => 'Authentication failed'];
        }

        if (empty($body['messagesPayload']) || !is_array($body['messagesPayload'])) {
            return ['__status' => 400, 'status' => 'error', 'message' => 'Invalid payload'];
        }

        $wt     = new CamilaWorkTable();
        $wt->db = $_CAMILA['db'];

        $fields = [
            'Data/ora', 'Num. Messaggio', 'Chiamante', 'Chiamato',
            'Messaggio', 'Servizio', 'Necessaria risposta', 'Priorità',
            'Canale origine', 'Tipo Contenuto', 'Latitudine', 'Longitudine',
            'Note', 'Stato elaborazione',
            'Update Id', 'Message Id', 'Chat Id', 'User Id', 'Username',
            'Update Type', 'File Id', 'Received Date', 'Payload',
        ];

        $processedCount = 0;
        $insertedCount  = 0;
        $updatedCount   = 0;
        $errorCount     = 0;

        $logFile = rtrim(CAMILA_LOG_DIR, '/\\') . '/radio-messages.log';
        $log     = function(string $msg) use ($logFile): void {
            file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL, FILE_APPEND);
        };

        foreach ($body['messagesPayload'] as $entry) {
            $msgId    = (string) ($entry['id'] ?? '');
            $dataOra  = isset($entry['timestamp']) ? date('Y-m-d H:i:s', $entry['timestamp']) : date('Y-m-d H:i:s');
            $priorita = !empty($entry['highPriority']) ? 'ALTA' : 'MEDIA';
            // emoji would make the query fail on utf8 columns, as for Telegram
            $from    = sc_utf8_sanitize((string) ($entry['from'] ?? ''), '');
            $to      = sc_utf8_sanitize((string) ($entry['to']   ?? ''), '');
            $text    = sc_utf8_sanitize((string) ($entry['text'] ?? ''));
            $payload = sc_utf8_sanitize(json_encode($entry, JSON_UNESCAPED_UNICODE));

            $esisteId = '';
            if ($msgId !== '') {
                $db  = $_CAMILA['db'];
                $chk = "SELECT id FROM \${" . SC_WT_COMUNICAZIONI . "}"
                     . " WHERE \${" . SC_WT_COMUNICAZIONI . ".Num. Messaggio}=" . $db->qstr($msgId)
                     . " AND \${"   . SC_WT_COMUNICAZIONI . ".Canale origine}='Radio'"
                     . " LIMIT 1";
                $rs = $wt->startExecuteQuery($chk, true, ADODB_FETCH_ASSOC);
                if ($rs && !$rs->EOF) {
                    $esisteId = (string) ($rs->fields['id'] ?? '');
                }
                $wt->endExecuteQuery();
            }

            if ($esisteId !== '') {
                $db  = $_CAMILA['db'];
                $upd = "UPDATE \${" . SC_WT_COMUNICAZIONI . "}"
                     . " SET \${" . SC_WT_COMUNICAZIONI . ".Data/ora}="       . $db->qstr($dataOra)
                     . ", \${"    . SC_WT_COMUNICAZIONI . ".Chiamante}="      . $db->qstr($from)
                     . ", \${"    . SC_WT_COMUNICAZIONI . ".Chiamato}="       . $db->qstr($to)
                     . ", \${"    . SC_WT_COMUNICAZIONI . ".Messaggio}="      . $db->qstr($text)
                     . ", \${"    . SC_WT_COMUNICAZIONI . ".Priorità}="       . $db->qstr($priorita)
                     . ", \${"    . SC_WT_COMUNICAZIONI . ".Update Type}="    . $db->qstr('edited_message')
                     . ", \${"    . SC_WT_COMUNICAZIONI . ".Payload}="        . $db->qstr($payload)
                     . " WHERE id=" . $db->qstr($esisteId);
                $result = $wt->startExecuteQuery($upd, false);
                $result === false ? $errorCount++ : $updatedCount++;
            } else {
                $values = [
                    $dataOra,
                    $msgId,
                    $from,
                    $to,
                    $text,
                    'Sala Radio', '', $priorita,
                    'Radio', 'Testo',
                    null, null, '', '',
                    '', $msgId, '', '', '',
                    'message', '', date('Y-m-d H:i:s'),
                    $payload,
                ];
                $result = $wt->insertRow(SC_WT_COMUNICAZIONI, defined('CAMILA_LANG') ? CAMILA_LANG : 'it', $fields, $values, 'sala-radio');
                if ($result === false) {
                    $log("insertRow FAILED id={$msgId} err=" . $wt->db->ErrorMsg());
                    $errorCount++;
                } else {
                    $log("insertRow OK id={$msgId}");
                    $insertedCount++;
                }
            }

            $processedCount++;
        }

        return [
            'status'         => 'success',
            'message'        => 'Data processed successfully',
            'inserted_count' => $insertedCount,
            'updated_count'  => $updatedCount,
            'error_count'    => $errorCount,
        ];
    }],

    // -------------------------------------------------------------------------
    'GET /status' => function(array $params, ?array $body, array $path): array {
        return ['status' => 'ok'];
    },

];
