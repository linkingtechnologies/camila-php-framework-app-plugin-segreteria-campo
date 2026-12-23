# Design — totem

## Architettura

Endpoint **plugin handler** PHP registrato in `plugins/segreteria-campo/api/handlers.inc.php` e caricato da `CamilaPluginController` dentro il router di php-crud-api. Il prefisso `/segreteria-campo` viene preposto automaticamente dal plugin loader.

L'endpoint è **privato**: passa per il middleware chain standard di php-crud-api (`dbAuth`, `apiKeyDbAuth`, `authorization`). Richiede sessione Camila attiva o API key nell'header `X-API-Key`.

I dati vengono letti dal worktable Camila `VOLONTARI PREACCREDITATI` tramite `CamilaWorkTable::startExecuteQuery` con sintassi `${...}` per la risoluzione dei nomi fisici di tabella e colonna.

---

## Endpoint

### GET /segreteria-campo/organization-codes

`GET /segreteria-campo/totem/organization-codes` è lo stesso endpoint, con il nome usato dal totem e dalle pagine di check-in, check-out e stato organizzazioni.

**Auth:** privata (richiede sessione Camila o API key)

| Chiamata | Chi | Risposta |
|---|---|---|
| `?code=12345678` | ogni utente autenticato | la sola organizzazione con quel codice, o un elenco vuoto |
| senza `code` | amministratori (gli altri ricevono 403) | tutte le organizzazioni |

Il totem e le pagine di check-in, check-out e stato organizzazioni chiedono un codice alla volta, quindi un account totem o operatore non può scaricare tutti i codici da questa API. Un totem che lavora offline deve scaricare l'elenco con un account amministratore.
**Sorgente dati:** worktable `VOLONTARI PREACCREDITATI`, colonne `ORGANIZZAZIONE`, `PROVINCIA`, `CODICE ORGANIZZAZIONE`. Le righe senza organizzazione sono ignorate.

**Risposta (200):**
```json
{
  "data": [
    { "organizzazione": "Croce Rossa Milano", "provincia": "MI", "codice-organizzazione": "CRI-MI-001", "code": 48293716 },
    { "organizzazione": "Protezione Civile Cremona", "provincia": "CR", "codice-organizzazione": "PC-CR-042", "code": 88345210 }
  ]
}
```

---

## Il codice numerico

`code` è `CamilaCode::numeric(<organizzazione>, 'organization')` del framework: 8 cifre ricavate con un HMAC dal nome. La chiave è quella predefinita del framework, uguale in tutte le installazioni, salvo che esista `var/code.key`.

- Stessa organizzazione, stesso codice; maiuscole e spazi in più non contano.
- Con la chiave predefinita, che è pubblica, chi conosce il nome di un'organizzazione può calcolarne il codice: serve a guidare chi usa il totem, non è un segreto.
- Due organizzazioni con lo stesso codice sono molto improbabili, non impossibili: il totem usa la prima.
- Se si usa `var/code.key`, va conservato insieme al database: se cambia o si perde, cambiano tutti i codici.

I report che stampano i QR non ripetono il calcolo: usano il componente `numeric-code` con gli stessi `context` e `digits` (`templates/it/HOME_Elenco preaccreditamenti intervento.xml`, e `EVENTI_Modulo accreditamento.xml` del plugin `preaccreditamenti`). Vedi la [guida ai report XML](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/REPORT-XML-GUIDE.md).

### Il report e gli account totem

Il report "Elenco preaccreditamenti intervento" contiene tutti i codici e i codici fiscali dei volontari. Ha `<groups>default</groups>`: lo generano gli amministratori e il gruppo `default`, anche scrivendone l'indirizzo. **Un account totem deve stare in un altro gruppo** (per esempio `totem`, da gestione utenti), altrimenti la regola non lo esclude. Se gli operatori usano altri gruppi, vanno aggiunti a `<groups>`.

### QR stampati da un'altra installazione

Il modulo di accreditamento di `preaccreditamenti` è stampato di solito da un'installazione diversa da quella del campo. Senza `var/code.key` i codici coincidono da soli. Chi vuole codici non calcolabili scrive a mano un segreto in `var/code.key` e lo copia in tutte e due le installazioni, prima di stampare i moduli. Con il file in una sola delle due, il totem risponde «Codice non riconosciuto».

---

## File

| File | Ruolo |
|---|---|
| `plugins/segreteria-campo/api/handlers.inc.php` | Implementazione handler `GET /organization-codes` |
