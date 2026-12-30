# Plan B Form

[OpnForm](https://github.com/OpnForm/OpnForm) `v2.10.0` adattato per un'istanza gestita con più clienti: un superadmin su tutto, ogni cliente chiuso nel suo workspace.

Licenza AGPLv3, la stessa di OpnForm (vedi `LICENSE`); il copyright del progetto originale resta ai suoi autori. La cartella `api/app/Enterprise/` di OpnForm ha una licenza propria: non viene modificata né usata.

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
| Source code nel menu | presente | presente |
| Invito di un membro | parte, senza richiesta di upgrade | — |

Nessun 401 o 403 navigando Home, membri, editor, integrazioni e impostazioni.
