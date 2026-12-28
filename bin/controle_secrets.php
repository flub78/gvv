#!/usr/bin/env php
<?php
/**
 * Refuse les secrets, les bases de données et les documents privés en clair
 * avant qu'ils n'entrent dans le dépôt, qui est public.
 *
 *   php bin/controle_secrets.php --index       ce qui va être commité
 *   php bin/controle_secrets.php --commits A..B  chaque commit d'une branche
 *   php bin/controle_secrets.php --arbre       tous les fichiers suivis
 *
 * Appelé par bin/hooks/pre-commit et par .github/workflows/secrets.yml.
 * Activation du hook, une fois par clone :
 *
 *   git config core.hooksPath bin/hooks
 *
 * Une valeur sans danger (exemple, donnée de test) s'accepte en ajoutant
 * « secret-autorise » en commentaire sur sa ligne. La valeur trouvée n'est
 * jamais affichée : la sortie de la CI est publique.
 *
 * Code de retour : 0 rien trouvé, 1 refus, 2 erreur d'utilisation ou de git.
 */

const MARQUE_AUTORISE = 'secret-autorise';

/** Seule base admise : le schéma initial, généré sans donnée de club */
const BASES_ADMISES = array('install/gvv_init.sql');

/** Dossiers chiffrés par git-crypt */
const DOSSIERS_CHIFFRES = array('doc/audit-securite/');

/** Bibliothèques externes, non modifiées */
const EXTERNES = '#^(?:system|vendor|user_guide|application/third_party'
    . '|assets/javascript/jquery[^/]*)(?:/|$)|\.min\.(?:js|css)$#';

const REGLES = array(
    'clé privée' => '/-----BEGIN (?:[A-Z]+ )*PRIVATE KEY-----/',
    'clé AWS' => '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
    'clé Google' => '/\bAIza[0-9A-Za-z_-]{35}\b/',
    'secret OAuth Google' => '/\bGOCSPX-[0-9A-Za-z_-]{20,}/',
    'jeton GitHub' => '/\b(?:gh[pousr]_[0-9A-Za-z]{36,}|github_pat_\w{50,})/',
    'jeton Slack' => '/\bxox[abposr]-[0-9A-Za-z-]{10,}/',
    'clé Stripe ou Anthropic' => '/\bsk[-_](?:live|ant)[-_][0-9A-Za-z_-]{16,}/',
    'mot de passe dans une adresse'
        => '#\b[a-z][a-z0-9+]{2,12}://[^\s:/@\'"<>$]+:[^\s/@\'"<>$]{6,}@#i',
    'empreinte de mot de passe' => '#\$(?:2[aby]\$\d\d|1)\$[./0-9A-Za-z]{22,}#',
    'contenu d\'une base'
        => '/^-- (?:MySQL dump|MariaDB dump|phpMyAdmin SQL Dump)/i',
);

/** Affectation d'une valeur littérale à un nom évocateur */
const AFFECTATION = '/(?:passw(?:or)?d|mot_de_passe|secret|token|api_?key'
    . '|private_?key|passphrase)\w*[\'"\]]*\s*(?:=>|=|:|,)\s*[\'"]'
    . '([^\'"\s$<>{}()]{10,})[\'"]/i';

function git(array $arguments)
{
    $commande = 'git -c core.quotePath=false '
        . implode(' ', array_map('escapeshellarg', $arguments));
    exec($commande, $lignes, $code);
    if ($code !== 0) {
        fwrite(STDERR, "Échec de git {$arguments[0]}\n");
        exit(2);
    }
    return $lignes;
}

/** Une valeur tirée au hasard mêle lettres et chiffres, sans se répéter */
function ressemble_a_un_secret($valeur)
{
    if (!preg_match('/\d/', $valeur) || !preg_match('/[a-z]/i', $valeur)) {
        return false;
    }
    $entropie = 0;
    foreach (count_chars($valeur, 1) as $nombre) {
        $p = $nombre / strlen($valeur);
        $entropie -= $p * log($p, 2);
    }
    return $entropie >= 3.2;
}

/** Règle qui refuse ce nom de fichier, ou null */
function refus_du_nom($chemin)
{
    if (in_array($chemin, BASES_ADMISES, true)) {
        return null;
    }
    if (preg_match('/\.(?:sql|dump|sqlite3?|mysql)(?:\.\w+)*$/i', $chemin)
            || preg_match('/(?:backup|sauvegarde|dump)[^\/]*'
                . '\.(?:zip|t?gz|tar|7z|bz2|xz|enc|gpg|csv)$/i', $chemin)) {
        return 'base de données ou sauvegarde';
    }
    if (preg_match('/(?:^|\/)\.?ht(?:passwd|passwords?)[^\/]*$/i', $chemin)) {
        return 'liste de mots de passe';
    }
    if (!preg_match(EXTERNES, $chemin)
            && preg_match('/\.(?:pem|p12|pfx|key)$|(?:^|\/)(?:\.env|id_rsa'
            . '|id_ed25519)$|^application\/config\/(?:database|config|google'
            . '|club)\.php$/i', $chemin)) {
        return 'fichier de configuration ou clé';
    }
    return null;
}

/** Règle qui refuse cette ligne, ou null */
function refus_de_la_ligne($ligne)
{
    if (strpos($ligne, MARQUE_AUTORISE) !== false) {
        return null;
    }
    foreach (REGLES as $nom => $motif) {
        if (preg_match($motif, $ligne)) {
            return $nom;
        }
    }
    if (preg_match_all(AFFECTATION, $ligne, $m)) {
        foreach ($m[1] as $valeur) {
            if (!preg_match('#^https?://#i', $valeur)
                    && ressemble_a_un_secret($valeur)) {
                return 'secret écrit en clair';
            }
        }
    }
    return null;
}

function dans_dossier_chiffre($chemin)
{
    foreach (DOSSIERS_CHIFFRES as $dossier) {
        if (strpos($chemin, $dossier) === 0) {
            return true;
        }
    }
    return false;
}

/**
 * Contrôle des fichiers ajoutés ou modifiés par une différence.
 *
 * @param array $difference arguments de git qui la désignent
 * @param string $version préfixe des fichiers : « : » pour l'index,
 *        « <commit>: » pour un commit
 */
function controler(array $difference, $version, $ou)
{
    $refus = array();
    $options = array('--no-ext-diff', '--no-textconv', '--no-color',
        '--no-renames', '--diff-filter=ACMT');
    $chemins = array_filter(git(array_merge($difference, $options,
        array('--name-only'))), 'strlen');
    foreach ($chemins as $chemin) {
        $regle = refus_du_nom($chemin);
        if ($regle) {
            $refus[] = "$ou$chemin : $regle";
        }
        if (dans_dossier_chiffre($chemin)) {
            $contenu = implode("\n",
                git(array('cat-file', 'blob', $version . $chemin)));
            if (strncmp($contenu, "\0GITCRYPT\0", 10) !== 0) {
                $refus[] = "$ou$chemin : document privé non chiffré"
                    . ' (git-crypt unlock, puis git add)';
            }
        }
    }
    $chemin = null;
    $numero = 0;
    $entete = true;
    foreach (git(array_merge($difference, $options, array('-U0')))
            as $ligne) {
        if (strncmp($ligne, 'diff --git ', 11) === 0) {
            $entete = true;
            $chemin = null;
        } elseif ($entete && strncmp($ligne, '+++ b/', 6) === 0) {
            $chemin = rtrim(substr($ligne, 6), "\t");
        } elseif (preg_match('/^@@ -\S+ \+(\d+)/', $ligne, $m)) {
            $entete = false;
            $numero = (int) $m[1];
        } elseif (!$entete && $chemin !== null && $ligne !== ''
                && $ligne[0] === '+') {
            $regle = preg_match(EXTERNES, $chemin)
                || in_array($chemin, BASES_ADMISES, true)
                ? null : refus_de_la_ligne(substr($ligne, 1));
            if ($regle) {
                $refus[] = "$ou$chemin:$numero : $regle";
            }
            $numero++;
        }
    }
    return $refus;
}

$mode = $argv[1] ?? '';
$racine = git(array('rev-parse', '--show-toplevel'));
chdir($racine[0]);
// Arbre vide de git : point de départ d'un dépôt sans commit
$vide = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';

if ($mode === '--index' && $argc === 2) {
    $refus = controler(array('diff', '--cached'), ':', '');
} elseif ($mode === '--commits' && $argc === 3 && $argv[2][0] !== '-') {
    $refus = array();
    foreach (git(array('rev-list', '--no-merges', '--reverse', $argv[2]))
            as $commit) {
        $refus = array_merge($refus, controler(
            array('show', '--format=', $commit), $commit . ':',
            substr($commit, 0, 8) . ' '));
    }
} elseif ($mode === '--arbre' && $argc === 2) {
    $refus = controler(array('diff', $vide, 'HEAD'), 'HEAD:', '');
} else {
    fwrite(STDERR, "Usage : php bin/controle_secrets.php"
        . " --index | --commits A..B | --arbre\n");
    exit(2);
}

if (!$refus) {
    echo "Contrôle des secrets : rien à signaler.\n";
    exit(0);
}
echo "Contrôle des secrets : " . count($refus) . " refus\n  "
    . implode("\n  ", $refus) . "\n\n"
    . "Le dépôt est public et son historique garde tout. Retirez ces\n"
    . "éléments du commit. Exemple ou donnée de test sans danger : ajoutez\n"
    . "« " . MARQUE_AUTORISE . " » en commentaire sur la ligne.\n";
exit(1);
