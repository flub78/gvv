# Playwright tests for GVV

## Prerequisites

The playwright tests require Node.js and npm to be installed.

They are also dependent on the "Test database" which contains predefined users and data. You can generate this test database by navigating to `/admin/generate_test_database` in your GVV installation.

This method generates the database (install/base_de_test.enc.zip, never committed to git) but does not load it. You must restore it into your test environment.

E-mails must be blocked on the tested server, otherwise the tests send real ones and use up the mail provider's credit. The run refuses to start until "Ne pas envoyer les e-mails (essais)" is enabled (Configuration, Messagerie tab), or `$config['email_bloque'] = TRUE;` is set in `application/config/program.php`.

## Configuration

### Base URL

By default, tests run against `http://gvv.net`. You can change the target URL using the `BASE_URL` environment variable:

```bash
# Run tests against default URL (http://gvv.net)
npx playwright test

# Run tests against a different URL
BASE_URL=https://staging.example.com npx playwright test
BASE_URL=https://prod.example.com npx playwright test
BASE_URL=http://localhost/gvv npx playwright test
```

You can also create a `.env` file (copy from `.env.example`) to set a persistent BASE_URL for your local environment.

## **Commandes Playwright:**

```bash
cd playwright
npx playwright test                       # Tous les tests
npx playwright test --headed              # Avec affichage navigateur
npx playwright test --project=chromium    # Tests parallèles (sans les projets sequential et rapprochements, à un seul worker)
npx playwright show-report                # Rapport HTML
npx playwright test --reporter=line       # Results in 
npx playwright test tests/archived-documents-email.spec.js  # to run a single test

BASE_URL=https://gvvg.flub78.net npx playwright test
```

● Résumé des commandes                                                          
                                                            
  Commande: cd playwright && npm test                                           
  Comportement: Tous les tests parallèles (sans les 3 destructeurs) — usage     
    quotidien                                                                   
  ────────────────────────────────────────                                      
  Commande: cd playwright && npm run test:all                                   
  Comportement: Suite complète : sequential d'abord, puis chromium
  ────────────────────────────────────────
  Commande: cd playwright && npm run test:sequential
  Comportement: Uniquement les 3 tests destructeurs, en séquentiel
  ────────────────────────────────────────
  Commande: cd playwright && npx playwright test
  Comportement: À éviter : race condition possible.


