# Plan B Form

[OpnForm](https://github.com/OpnForm/OpnForm) `v2.10.0` adattato per un'istanza gestita con più clienti: un superadmin su tutto, ogni cliente chiuso nel suo workspace.

Licenza AGPLv3, la stessa di OpnForm (vedi `LICENSE`); il copyright del progetto originale resta ai suoi autori. La cartella `api/app/Enterprise/` di OpnForm ha una licenza propria: non viene modificata né usata.

## Cosa cambia rispetto a OpnForm

- **Superadmin**: chi sta in `ADMIN_EMAILS`. Solo lui crea o elimina workspace e modelli di form, gestisce licenza, marchio e MCP, e nessuno può toglierlo da un workspace.
- **Clienti**: ognuno nel suo workspace. Chi viene rimosso dal suo unico workspace non entra più: sessioni e token vengono rifiutati (restano salvati e tornano validi se è invitato di nuovo). Chi è rimosso o esce da un workspace lascia lì i suoi form, che passano al superadmin. L'email del proprio account la cambia solo il superadmin.
- **Inviti**: la risposta non dice se l'indirizzo ha già un account, e le email del superadmin non si possono invitare né registrare.
- **Collegamenti**: ai clienti solo email e webhook. Le integrazioni create dal superadmin restano visibili e non modificabili, senza i loro indirizzi e account.
- **Posti e funzioni**: nessun limite di posti; le funzioni self-hosted sono attive (tranne l'SSO, spento per tutti).
- **Chiusure**: niente account collegati di altri utenti, mittente personalizzato solo con lo SMTP del workspace, SMTP solo verso host pubblici, CSS senza `</`, analytics solo Meta Pixel e Google Analytics (niente GTM), niente codice personalizzato dall'interfaccia.

Le modifiche sono patch numerate in `api/ritocchi/` e `ui/ritocchi/`, più i file nuovi in `*/aggiunte/`.

## Prove

    scripts/test_api.sh             # tutta la suite, con le nostre modifiche
    scripts/test_api.sh PlanB       # solo le nostre prove
    scripts/test_api.sh --pulito    # sorgente di OpnForm senza modifiche

Serve Docker. Il sorgente del tag finisce in `.lavoro/`, ignorata da git.

## Provare le immagini in locale

```bash
scripts/prepara.sh --pulito     # l'immagine dell'interfaccia parte dal sorgente intatto
docker build --platform linux/amd64 -t planb-form-api:locale api
docker build --platform linux/amd64 -f ui/Dockerfile --build-context opnform=.lavoro/upstream -t planb-form-ui:locale ui
docker compose -f compose.locale.yml up -d     # http://localhost:8880
python3 scripts/semina_locale.py               # utenti e form finti
docker compose -f compose.locale.yml down -v   # quando si ha finito
```

### Prova a mano dell'interfaccia (30/12/2026, 2.10.0)

Fatta in Chrome, come cliente e come superadmin.

| Cosa | Cliente | Superadmin |
|---|---|---|
| Create Workspace | assente | presente |
| Impostazioni del workspace | Leave workspace | Delete workspace |
| Connections, License, White label, MCP | assenti | presenti |
| SSO | assente | assente (spento per tutti) |
| Azioni sul superadmin fra i membri | assenti | — |
| Create Template | assente | presente |
| Integrazioni offerte | email e webhook | tutte |
| Scheda Slack creata dal superadmin | si vede, senza azioni | con azioni |
| AI | assente | presente |
| Blocco codice, campo codice, GTM | assenti | blocco assente |
| Sender Email senza SMTP del workspace | assente | — |
| Email del proprio account | bloccata | modificabile |
| Source code nel menu | presente | presente |
| Invito di un membro | parte, senza richiesta di upgrade | — |

Nessun 401 o 403 navigando Home, membri, editor, integrazioni e impostazioni.

## Immagini

L'immagine `planb-form-api` parte da quella ufficiale e contiene quindi anche `api/app/Enterprise/`, la cui licenza non consente di ridistribuirla: il pacchetto va tenuto **privato** (il server fa login su `ghcr.io`). Il repository può essere pubblico.

A ogni tag `v*`, se le prove passano, GitHub Actions pubblica `ghcr.io/giacomolanzi/planb-form-api` e `planb-form-ui` (`linux/amd64`). La versione è quella di OpnForm più il nostro numero: `2.10.0-pb.1`.

Si usano al posto delle immagini ufficiali in un `docker-compose.yml` di OpnForm. Variabili da controllare:

| Variabile | Dove | Perché |
|---|---|---|
| `ADMIN_EMAILS` | api, worker, scheduler | chi è superadmin |
| `FRONT_API_SECRET` = `NUXT_API_SECRET` | api e ui | senza, ricaricando la pagina si è disconnessi |

## Aggiornare OpnForm

1. Cambiare tag e commit in `scripts/prepara.sh`, le versioni in `api/Dockerfile` e riallineare `ui/Dockerfile` a `docker/Dockerfile.client` del nuovo tag.
2. `scripts/prepara.sh`: si ferma sul primo file originale cambiato. La patch si rifà con `scripts/ritocco.sh inizia api|ui NN`, si modifica il sorgente in `.lavoro/upstream`, poi `scripts/ritocco.sh salva api|ui NN-nome`.
3. `scripts/test_api.sh`: una rotta nuova va classificata in `prove/rotte.php`; ogni fallimento della suite ufficiale deve stare in `prove/fallimenti-attesi.txt` con la sua regola.
4. Prova a mano dell'interfaccia, prova su una copia del database, poi tag.

## Tornare indietro

Prima di ogni aggiornamento: backup del database e dei file caricati. Per tornare indietro si rimettono le immagini della versione precedente **e** il dump fatto prima del passaggio, perché le migrazioni del database non si annullano da sole.
