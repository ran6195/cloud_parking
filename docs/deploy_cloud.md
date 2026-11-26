# Messa in produzione del motore su Laravel Cloud

> **Nota (2026-11-05)**: l'ambiente Laravel Cloud attuale è una **proof of concept**. L'applicazione vera (il legacy CCParking) non viene toccata. I passi qui sotto servono a far funzionare la POC end-to-end; quando si andrà in produzione davvero, vanno ripetuti sull'ambiente definitivo.

## Da fare sull'ambiente Cloud (in ordine)

- [x] Comando di deploy con `php artisan engine:migrate --force` (passo 1)
- [x] Variabili `ENGINE_PAYMENTS_DRIVER=disabled`, `ENGINE_FORM_ONLINE_PAYMENTS=false`, `ENGINE_API_URL`, `ENGINE_CANCELLATION_URL`, `QUEUE_CONNECTION=sync` (passo 1)
- [x] Scheduler acceso sull'istanza `App` (passo 2)
- [x] Bucket **privato** per le ricevute, collegato come disco `receipts`, e `ENGINE_RECEIPTS_DISK=receipts` (passo 3)
- [x] Push dei commit locali, che fa partire il deploy (passo 4)
- [ ] `engine:client` per il CMS, poi `ENGINE_API_KEY` (passo 5)
- [ ] `engine:admin … --generate-password` (passo 5)
- [ ] Import dei listini dal dump legacy verso il database di Cloud (passo 5)
- [ ] Nuovo deploy, poi `engine:check` e `/api/v1/health` (passi 5–6)
- [ ] Più avanti: email vere, PayPal, dominio, backup del database (passo 7)

Stato rilevato il 2026-11-05 con la CLI `cloud` (v0.6, richiede PHP ≥ 8.4: `/opt/homebrew/opt/php/bin/php ~/.composer/vendor/bin/cloud …`):

| Risorsa | Valore |
|---|---|
| Applicazione | `cloud_parking` (eu-central-1), **push-to-deploy attivo** sul branch `main` |
| Ambiente | `production` · `env-a2ac4405-8bc8-4218-a8a2-51e47915bb83` · https://cloud-parking-production-4ohiza.laravel.cloud |
| Istanza | `App` · `inst-a2ac4405-9119-4b36-baa5-f50247241749` · flex-512mb, ibernazione attiva, scheduler acceso (2026-11-26) |
| Database | Neon Serverless Postgres `cloud-parking-postgres`, database `production`, connessione diretta (senza pooler) |
| Bucket | `cloud_parking_production`, R2, **pubblico** (media del CMS) |
| Bucket ricevute | `cloud_parking_receipts`, R2, **privato**, disco `receipts`, chiave `receipts-app` (2026-11-26) |
| Deploy command | `php artisan migrate --force` + `php artisan engine:migrate --force` (2026-11-26) |

Il motore usa lo **schema `engine`** dello stesso database e lo imposta con `search_path` all'apertura della connessione. Funziona perché la connessione di Cloud è diretta. Se in futuro si passasse all'endpoint con pooler (`-pooler` nel nome dell'host), il motore andrebbe spostato in un database a parte.

Nei comandi che seguono: `cloud` = `/opt/homebrew/opt/php/bin/php ~/.composer/vendor/bin/cloud`.

## 1. Prima del deploy: comando di deploy e variabili

```bash
cloud environment:update production --force \
  --deploy-command=$'php artisan migrate --force\nphp artisan engine:migrate --force'

cloud env:vars production --action=append --key=ENGINE_PAYMENTS_DRIVER --value=disabled --force
cloud env:vars production --action=append --key=ENGINE_FORM_ONLINE_PAYMENTS --value=false --force
cloud env:vars production --action=append --key=ENGINE_API_URL --value=https://cloud-parking-production-4ohiza.laravel.cloud/api/v1 --force
cloud env:vars production --action=append --key=ENGINE_CANCELLATION_URL --value='https://cloud-parking-production-4ohiza.laravel.cloud/prenotazione/annulla/{token}' --force
cloud env:vars production --action=set    --key=QUEUE_CONNECTION --value=sync --force
```

- **`disabled`**: senza credenziali PayPal si prenota solo con pagamento in parcheggio. Il form del CMS nasconde l'opzione online, e il motore rifiuta comunque i preventivi online.
- **`QUEUE_CONNECTION=sync`**: email e ricevute partono durante la richiesta. Con questi volumi va bene e non serve un worker, che con l'ibernazione verrebbe interrotto. Più avanti si può passare a una Managed Queue.

## 2. Scheduler

```bash
cloud instance:update inst-a2ac4405-9119-4b36-baa5-f50247241749 --uses-scheduler=true --force
```

L'unica attività è `engine:expire-pending`, **ogni ora**. Il posto si libera comunque alla scadenza del pagamento, e l'intervallo orario lascia ibernare l'app.

## 3. Ricevute su un bucket privato

Le ricevute contengono dati personali, quindi **non** vanno nel bucket pubblico.

```bash
cloud bucket:create --name=cloud_parking_receipts --visibility=private --jurisdiction=eu --region=eu-central-1 \
  --key-name=receipts-app --key-permission=read_write \
  --allowed-origins=https://cloud-parking-production-4ohiza.laravel.cloud
```

Dalla dashboard: collega il bucket all'ambiente `production` come disco **`receipts`**. Poi:

```bash
cloud env:vars production --action=append --key=ENGINE_RECEIPTS_DISK --value=receipts --force
```

## 4. Deploy

Il push su `main` avvia il deploy. Il comando di deploy crea lo schema `engine` e le sue tabelle. Le variabili modificate valgono dal deploy successivo.

## 5. Dopo il deploy: client del CMS, utente del pannello, listini

```bash
cloud command:run production --cmd='php artisan engine:client "Form del CMS" cms --origin=https://cloud-parking-production-4ohiza.laravel.cloud'
# copia la chiave sk_ stampata, poi:
cloud env:vars production --action=append --key=ENGINE_API_KEY --value=sk_... --force

cloud command:run production --cmd='php artisan engine:admin fcorsanello@gmail.com --name=Francesco --generate-password'
# la password compare una volta sola nell'output: copiala
```

**Listini**: si importano dal dump legacy in locale, scrivendo direttamente nel database di Cloud. Prendi le credenziali dalla dashboard (Database → Connect) oppure con `cloud database-cluster:get plain-snow-64719676 --json --show-sensitive`.

```bash
docker compose --profile legacy up -d legacy
ENGINE_DB_URL='postgresql://laravel:<password>@ep-nameless-cherry-a2rmn7yk.aws-eu-central-1.pg.laravel.cloud:5432/production?sslmode=require' \
  php artisan engine:import-legacy-exceptions --dry-run
# se il report va bene, ripeti senza --dry-run
```

Poi un deploy per far leggere `ENGINE_API_KEY`: un nuovo push, oppure `cloud deploy`.

## 6. Verifica

```bash
cloud command:run production --cmd='php artisan engine:check'
curl https://cloud-parking-production-4ohiza.laravel.cloud/api/v1/health
```

`engine:check` elenca cosa va (✔), cosa manca (✘, con il comando per sistemarlo) e gli avvisi (!).

## 7. Più avanti

| Cosa | Come |
|---|---|
| **Email vere** | Oggi `MAIL_MAILER` di Cloud non è configurato. Scegli un servizio (Resend, Postmark, SMTP…) e imposta `MAIL_MAILER`, le sue credenziali e `MAIL_FROM_ADDRESS`. Poi, nel pannello `/motore` → Impostazioni, l'email del gestore |
| **PayPal** | `ENGINE_PAYMENTS_DRIVER=paypal`, `PAYPAL_MODE=live`, `PAYPAL_CLIENT_ID`, `PAYPAL_SECRET`. Registra il webhook `https://<dominio>/api/v1/webhooks/paypal` con gli eventi `CHECKOUT.ORDER.APPROVED` e `PAYMENT.CAPTURE.COMPLETED`, poi imposta `PAYPAL_WEBHOOK_ID`. Infine `ENGINE_FORM_ONLINE_PAYMENTS=true` e `ENGINE_FORM_PAYPAL_BUTTONS=true` |
| **Dominio** | Collegato il dominio, aggiorna `ENGINE_API_URL`, `ENGINE_CANCELLATION_URL` e le origini del client `cms` (pannello → Client API) |
| **Backup** | Il cluster ha `retention_days: 0`: attiva il ripristino point-in-time o gli snapshot |
