# Plan B Form

[OpnForm](https://github.com/OpnForm/OpnForm) `v2.10.0` adattato per un'istanza gestita con più clienti: un superadmin su tutto, ogni cliente chiuso nel suo workspace.

Licenza AGPLv3, la stessa di OpnForm (vedi `LICENSE`); il copyright del progetto originale resta ai suoi autori. La cartella `api/app/Enterprise/` di OpnForm ha una licenza propria: non viene modificata né usata.

## Prove

    scripts/test_api.sh             # tutta la suite, con le nostre modifiche
    scripts/test_api.sh PlanB       # solo le nostre prove
    scripts/test_api.sh --pulito    # sorgente di OpnForm senza modifiche

Serve Docker. Il sorgente del tag finisce in `.lavoro/`, ignorata da git.
