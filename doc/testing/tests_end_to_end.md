# Les tests de bout en bout

Ils simulent un utilisateur qui interagit avec l'application à l'aide d'un navigateur. Les tests pilotent le navigateur et vérifient ce qui est affiché.

Ils sont écrits avec Playwright : voir `playwright/README.md`.

    cd playwright; npx playwright test --reporter=line

## En cas d'erreur

* Relancez les tests individuellement
* Vérifiez les copies d'écran des tests en échec
* Relancez et déboguez sur un serveur local
