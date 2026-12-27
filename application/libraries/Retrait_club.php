<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Retrait d'un club de l'hébergement commun (conception multi-clubs §8 ;
 * EF20, EF31), en deux temps :
 *
 *   1. préparer() : désactive le club, puis produit son archive de remise
 *      dans plateforme/remises/ : dump de sa base, ses fichiers (config, avec
 *      ses clés de données, uploads, backups, storage, public), un
 *      LISEZMOI.txt (version, niveau de la base, réinstallation,
 *      déchiffrement) et un manifeste.json. Rien n'est supprimé.
 *   2. supprimer() : sur confirmation (saisie de l'identifiant), une fois
 *      une archive de remise produite, retire le club de l'index et supprime
 *      son répertoire. La base et son utilisateur, que GVV n'a pas créés,
 *      sont indiqués à l'opérateur, qui les supprime avec les outils de son
 *      serveur.
 *
 * L'archive contient les données du club en clair, clés comprises : elle est
 * rangée hors de la racine web, en 0640, jusqu'à ce que l'opérateur la
 * supprime (supprimer_archive()).
 *
 * Chargeable avant CodeIgniter.
 */
require_once __DIR__ . '/Registre_clubs.php';
require_once __DIR__ . '/Base_club.php';

class Retrait_club {

    /** Répertoires du club remis, s'ils existent ; logs et tmp ne le sont pas */
    const REPERTOIRES = array('config', 'uploads', 'backups', 'storage', 'public');

    /** Nom d'une archive de remise : <club>_remise_<AAAAMMJJ_HHMMSS>.tar.gz */
    const MOTIF_ARCHIVE = '/^([a-z0-9][a-z0-9-]{0,31})_remise_(\d{8}_\d{6})\.tar\.gz$/';

    const MYSQLDUMP = '/usr/bin/mysqldump';

    private $data_root;
    private $niveau_code;

    /** @var string version du code, pour le LISEZMOI de l'archive en cours */
    private $version_gvv = '';

    /** @var Registre_clubs */
    private $registre;

    /**
     * @param string $data_root racine des données
     * @param int $niveau_code niveau de migration attendu par le code
     */
    public function __construct($data_root, $niveau_code) {
        $this->data_root = rtrim($data_root, '/');
        $this->niveau_code = (int) $niveau_code;
        $this->registre = new Registre_clubs($this->data_root);
    }

    // ------------------------------------------------------------------
    // 1. Préparation : désactivation et archive de remise

    /**
     * Désactive le club et produit son archive de remise. Le club reste
     * désactivé si la production échoue : il peut être réactivé.
     *
     * @param string $version_gvv version du code (commit, date), pour le LISEZMOI
     * @return array archive (nom), chemin, taille, niveau_base, desactive
     *         (vrai si le club vient d'être désactivé)
     * @throws RuntimeException club non déclaré, base inaccessible, dump ou
     *         archive impossible (aucune archive partielle ne reste)
     */
    public function preparer($club, $version_gvv) {
        $this->version_gvv = (string) $version_gvv;
        $declaration = $this->registre->lire($club);
        $desactive = $this->registre->desactiver($club);
        $niveau_base = Base_club::niveau_migration($declaration['base']);

        $remises = $this->repertoire_remises();
        $date = date('Ymd_His');
        $nom = $club . '_remise_' . $date . '.tar.gz';
        $archive = $remises . '/' . $nom;
        $travail = $remises . '/.travail_' . $club . '_' . getmypid();
        $partielle = $archive . '.partiel';
        try {
            if (!@mkdir($travail, 0700)) {
                throw new RuntimeException("impossible de créer $travail");
            }
            $this->dump($declaration['base'], $travail . '/base.sql');
            $repertoires = $this->repertoires_presents($club);
            $this->ecrire($travail . '/manifeste.json', json_encode(array(
                'format' => 'remise-1',
                'club' => $club,
                'date' => date('c'),
                'version_gvv' => $this->version_gvv,
                'niveau_base' => $niveau_base,
                'niveau_code' => $this->niveau_code,
                'base' => array('database' => $declaration['base']['database']),
                'repertoires' => $repertoires,
            ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            $this->ecrire($travail . '/LISEZMOI.txt', $this->lisezmoi($club, $niveau_base, $repertoires));
            $this->tar($partielle, $club . '_remise_' . $date, $this->repertoire_club($club), $repertoires, $travail,
                array('base.sql', 'manifeste.json', 'LISEZMOI.txt'));
            @chmod($partielle, 0640);
            if (!@rename($partielle, $archive)) {
                throw new RuntimeException("impossible d'écrire $archive");
            }
        } finally {
            clearstatcache();
            if (is_file($partielle)) {
                @unlink($partielle);
            }
            self::supprimer_arborescence($travail);
        }
        return array('archive' => $nom, 'chemin' => $archive, 'taille' => filesize($archive),
            'niveau_base' => $niveau_base, 'desactive' => $desactive);
    }

    /**
     * Archives de remise présentes, la plus récente en premier.
     *
     * @param string|null $club celles d'un club seulement
     * @return array[] archive, club, date (AAAAMMJJ_HHMMSS), taille, chemin
     */
    public function archives($club = null) {
        $liste = array();
        foreach (glob($this->data_root . '/plateforme/remises/*_remise_*.tar.gz') ?: array() as $chemin) {
            if (!preg_match(self::MOTIF_ARCHIVE, basename($chemin), $m) || ($club !== null && $m[1] !== $club)) {
                continue;
            }
            $liste[] = array('archive' => basename($chemin), 'club' => $m[1], 'date' => $m[2],
                'taille' => filesize($chemin), 'chemin' => $chemin);
        }
        usort($liste, function ($a, $b) {
            return strcmp($b['date'], $a['date']);
        });
        return $liste;
    }

    /**
     * Chemin d'une archive de remise désignée par son nom.
     *
     * @throws RuntimeException nom invalide ou archive absente
     */
    public function chemin_archive($nom) {
        if (!is_string($nom) || !preg_match(self::MOTIF_ARCHIVE, $nom)) {
            throw new RuntimeException("nom d'archive de remise invalide");
        }
        $chemin = $this->data_root . '/plateforme/remises/' . $nom;
        if (!is_file($chemin)) {
            throw new RuntimeException("archive de remise $nom absente");
        }
        return $chemin;
    }

    /**
     * Supprime une archive de remise, une fois remise au club.
     *
     * @throws RuntimeException nom invalide, archive absente ou suppression impossible
     */
    public function supprimer_archive($nom) {
        $chemin = $this->chemin_archive($nom);
        if (!@unlink($chemin)) {
            throw new RuntimeException("impossible de supprimer $chemin");
        }
    }

    // ------------------------------------------------------------------
    // 2. Suppression du club

    /**
     * Raisons de refuser la suppression du club, sans rien modifier.
     *
     * @param string $confirmation identifiant du club saisi par l'opérateur
     * @return string[] vide si la suppression est possible
     */
    public function erreurs_suppression($club, $confirmation) {
        try {
            $d = $this->registre->lire($club);
        } catch (RuntimeException $e) {
            return array($e->getMessage());
        }
        $e = array();
        if ($d['statut'] !== 'desactive') {
            $e[] = "le club $club est actif : préparez d'abord son retrait, qui le désactive";
        }
        $archives = $this->archives($club);
        if (!$archives) {
            $e[] = "aucune archive de remise du club $club : préparez d'abord son retrait";
        } elseif (!$this->archive_a_jour($club, $archives)) {
            $e[] = "la dernière archive de remise du club $club est antérieure à sa"
                . " dernière réactivation ou modification : préparez à nouveau son retrait";
        }
        if ((string) $confirmation !== $club) {
            $e[] = "saisissez l'identifiant du club, $club, pour confirmer la suppression";
        }
        $bloques = $this->non_supprimables($this->repertoire_club($club));
        if ($bloques) {
            $e[] = 'fichiers que le serveur ne peut pas supprimer (droits) : ' . implode(', ', array_slice($bloques, 0, 5))
                . (count($bloques) > 5 ? sprintf(' et %d autre(s)', count($bloques) - 5) : '');
        }
        return $e;
    }

    /**
     * Supprime le club : retire sa déclaration et l'index, puis son répertoire.
     * Les archives de remise sont gardées.
     *
     * @return array base (hostname, database, username) à supprimer par l'opérateur
     * @throws RuntimeException refus (rien n'est modifié), ou suppression
     *         interrompue (le club n'est plus déclaré ; le message nomme ce qui reste)
     */
    public function supprimer($club, $confirmation) {
        $erreurs = $this->erreurs_suppression($club, $confirmation);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        $repertoire = $this->repertoire_club($club);
        $d = $this->registre->retirer($club, function () use ($repertoire) {
            self::supprimer_arborescence($repertoire);
            if (file_exists($repertoire)) {
                throw new RuntimeException("le club n'est plus déclaré, mais son répertoire $repertoire n'a pu être supprimé qu'en partie");
            }
        });
        return array('hostname' => $d['base']['hostname'], 'database' => $d['base']['database'],
            'username' => $d['base']['username']);
    }

    /** Taille lisible d'un fichier (Ko, Mo, Go) */
    public static function taille_lisible($octets) {
        $unites = array('o', 'Ko', 'Mo', 'Go', 'To');
        $i = 0;
        while ($octets >= 1024 && $i < count($unites) - 1) {
            $octets /= 1024;
            $i++;
        }
        return ($i === 0 ? $octets : number_format($octets, 1, ',', ' ')) . ' ' . $unites[$i];
    }

    // ------------------------------------------------------------------

    private function repertoire_club($club) {
        return $this->data_root . '/clubs/' . $club;
    }

    private function repertoire_remises() {
        $dir = $this->data_root . '/plateforme/remises';
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 02770, true) && !is_dir($dir)) {
                throw new RuntimeException("impossible de créer $dir");
            }
            @chmod($dir, 02770);
        }
        return $dir;
    }

    private function repertoires_presents($club) {
        $dir = $this->repertoire_club($club);
        return array_values(array_filter(self::REPERTOIRES, function ($r) use ($dir) {
            return is_dir($dir . '/' . $r);
        }));
    }

    /**
     * Dump de la base ; le mot de passe passe par un fichier d'options 0600,
     * jamais sur la ligne de commande.
     */
    private function dump(array $base, $fichier) {
        if (!is_executable(self::MYSQLDUMP)) {
            throw new RuntimeException(self::MYSQLDUMP . ' introuvable');
        }
        $options = dirname($fichier) . '/mysql.cnf';
        // Messages à part : mêlés au dump, un simple avertissement le corromprait
        $messages = dirname($fichier) . '/mysqldump.err';
        $mdp = str_replace(array('\\', '"'), array('\\\\', '\\"'), (string) $base['password']);
        $this->ecrire($options, "[client]\npassword=\"$mdp\"\n", 0600);
        try {
            $cmd = escapeshellarg(self::MYSQLDUMP)
                . ' --defaults-extra-file=' . escapeshellarg($options)
                . ' --host=' . escapeshellarg($base['hostname'])
                . ' --user=' . escapeshellarg($base['username'])
                . ' --single-transaction --no-tablespaces --routines'
                . ' ' . escapeshellarg($base['database'])
                . ' > ' . escapeshellarg($fichier)
                . ' 2> ' . escapeshellarg($messages);
            exec($cmd, $sortie, $code);
            if ($code !== 0) {
                $message = is_file($messages) ? trim((string) file_get_contents($messages, false, null, 0, 500)) : '';
                throw new RuntimeException("dump de la base {$base['database']} impossible (code $code) : $message");
            }
            $avertissements = is_file($messages) ? trim((string) file_get_contents($messages, false, null, 0, 2000)) : '';
            if ($avertissements !== '' && function_exists('gvv_info')) {
                gvv_info("Retrait : avertissements de mysqldump pour {$base['database']} : $avertissements");
            }
        } finally {
            @unlink($options);
            @unlink($messages);
        }
    }

    /**
     * Archive tar.gz : les répertoires du club et les fichiers de travail,
     * sous un même dossier racine.
     */
    private function tar($archive, $racine, $dir_club, array $repertoires, $dir_travail, array $fichiers) {
        $transformation = 's,^,' . $racine . '/,';
        $cmd = 'tar -czf ' . escapeshellarg($archive) . ' --transform ' . escapeshellarg($transformation)
            . ($repertoires ? ' -C ' . escapeshellarg($dir_club) . ' ' . implode(' ', array_map('escapeshellarg', $repertoires)) : '')
            . ' -C ' . escapeshellarg($dir_travail) . ' ' . implode(' ', array_map('escapeshellarg', $fichiers)) . ' 2>&1';
        exec($cmd, $sortie, $code);
        if ($code !== 0) {
            throw new RuntimeException("archive de remise impossible (tar, code $code) : "
                . implode(' ; ', array_slice($sortie, 0, 5)));
        }
    }

    private function ecrire($fichier, $contenu, $mode = 0600) {
        if (@file_put_contents($fichier, $contenu) === false || !@chmod($fichier, $mode)) {
            throw new RuntimeException("impossible d'écrire $fichier");
        }
    }

    /**
     * Une archive a-t-elle été produite depuis la dernière écriture de la
     * déclaration du club (désactivation, réactivation, changement
     * d'adresses) ? Une archive plus ancienne ne contient pas les données
     * d'une période où le club a pu être actif.
     *
     * @param array[] $archives archives du club (archives())
     */
    private function archive_a_jour($club, array $archives) {
        clearstatcache();
        $declaration = @filemtime(Plateforme_clubs::fichier_declaration($this->data_root, $club));
        if ($declaration === false) {
            return false;
        }
        foreach ($archives as $a) {
            if (@filemtime($a['chemin']) >= $declaration) {
                return true;
            }
        }
        return false;
    }

    /**
     * Entrées que l'utilisateur courant ne pourrait pas supprimer : il faut
     * pouvoir écrire dans chaque répertoire de l'arborescence.
     *
     * @return string[] chemins des répertoires en cause
     */
    private function non_supprimables($racine) {
        $bloques = array();
        if (!is_dir($racine)) {
            return $bloques;
        }
        if (!is_writable(dirname($racine))) {
            $bloques[] = dirname($racine);
        }
        $pile = array($racine);
        while ($pile) {
            $dir = array_pop($pile);
            if (is_link($dir)) {
                continue;
            }
            if (!is_writable($dir) || !is_readable($dir) || !is_executable($dir)) {
                $bloques[] = $dir;
                continue;
            }
            foreach (scandir($dir) ?: array() as $entree) {
                if ($entree !== '.' && $entree !== '..' && is_dir($dir . '/' . $entree) && !is_link($dir . '/' . $entree)) {
                    $pile[] = $dir . '/' . $entree;
                }
            }
        }
        return $bloques;
    }

    private static function supprimer_arborescence($chemin) {
        $chemin = rtrim($chemin, '/');
        if (is_link($chemin) || is_file($chemin)) {
            @unlink($chemin);
        } elseif (is_dir($chemin)) {
            foreach (scandir($chemin) ?: array() as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    self::supprimer_arborescence($chemin . '/' . $entree);
                }
            }
            @rmdir($chemin);
        }
    }

    /**
     * Notice remise au club avec l'archive.
     */
    private function lisezmoi($club, $niveau_base, array $repertoires) {
        $date = date('d/m/Y H:i');
        $liste = implode(', ', array_map(function ($r) { return "$r/"; }, $repertoires));
        return <<<TXT
Archive de remise du club « $club »
====================================

Produite le $date, au retrait du club de l'hébergement commun GVV.
Elle contient toutes les données du club EN CLAIR, clés comprises :
conservez-la en lieu sûr et ne la transmettez qu'au club.

Versions
--------
- Version de GVV : {$this->version_gvv}
- Niveau de la base (migration) : $niveau_base
- Niveau attendu par cette version de GVV : {$this->niveau_code}

Pour réinstaller le club, installez cette version de GVV ou une version
plus récente : une version plus récente met la base à jour à la première
connexion d'un administrateur (migrations). Une version plus ancienne ne
convient pas.

Contenu
-------
- base.sql : dump complet de la base du club (mysqldump).
- manifeste.json : club, date, versions, liste des répertoires.
- Répertoires du club : $liste
  - config/ : configuration propre au club, dont ses clés de données
    (helloasso_crypto.php, agenda_google.php) ;
  - uploads/ : fichiers déposés (documents, photos, pièces jointes) ;
  - backups/ : sauvegardes conservées sur le serveur ;
  - storage/, public/ : fichiers internes et images publiques.
Les sauvegardes hors site éventuelles ne sont pas dans cette archive :
demandez-les à l'opérateur de la plateforme.

Réinstaller une instance indépendante de GVV
--------------------------------------------
1. Installez GVV (voir sa documentation d'installation) sans lancer
   l'assistant sur la base.
2. Créez une base vide et son utilisateur, puis chargez le dump :
     mysql -u <utilisateur> -p <base> < base.sql
3. Avec une racine de données (application/config/paths.php, mode
   instance) : copiez les répertoires du club dans
   <racine>/clubs/<club>/. Sans racine de données : copiez config/* dans
   application/config/, uploads/ dans uploads/, backups/ dans backups/,
   public/ dans assets/images/ et storage/ dans application/storage/.
4. Renseignez application/config/database.php avec l'accès à la base.

Déchiffrer les sauvegardes de backups/
--------------------------------------
Les fichiers en .enc.zip ou .enc.tar.gz ont été chiffrés avec la phrase
secrète choisie par le club à la sauvegarde :
  openssl enc -d -aes-256-cbc -pbkdf2 -in <fichier>.enc.zip -out <fichier>.zip
Les autres ne sont pas chiffrés.

Déchiffrer les secrets enregistrés dans la base
-----------------------------------------------
Deux sortes de secrets sont chiffrées dans la base, chacune avec une clé
de config/. GVV les déchiffre lui-même une fois réinstallé avec ce
répertoire. Pour les lire hors de GVV, PHP suffit (php-cli, extensions
openssl et sodium, standard) :

1. Secrets HelloAsso (table paiements_en_ligne_config, colonne
   param_value, valeurs commençant par « enc:v1: »). AES-256-GCM ; la clé
   est le SHA-256 de helloasso_crypto_key (config/helloasso_crypto.php) ;
   la valeur est base64(iv 12 octets | tag 16 octets | texte chiffré) :
     php -r 'define("BASEPATH",1); \$config=[]; include "config/helloasso_crypto.php";
       \$k=hash("sha256",\$config["helloasso_crypto_key"],true);
       \$p=base64_decode(substr(\$argv[1],7));
       echo openssl_decrypt(substr(\$p,28),"aes-256-gcm",\$k,OPENSSL_RAW_DATA,substr(\$p,0,12),substr(\$p,12,16)),"\\n";' '<valeur>'

2. Jetons Google de l'agenda (table agenda_google_liaisons, colonne
   jeton_renouvellement). XSalsa20-Poly1305 (sodium secretbox) ; la clé
   est agenda_google_cle (config/agenda_google.php), en base64 ; la valeur
   est base64(nonce 24 octets | texte chiffré) :
     php -r 'define("BASEPATH",1); \$config=[]; include "config/agenda_google.php";
       \$k=base64_decode(\$config["agenda_google_cle"]);
       \$v=base64_decode(\$argv[1]);
       echo sodium_crypto_secretbox_open(substr(\$v,24),substr(\$v,0,24),\$k),"\\n";' '<valeur>'

TXT;
    }
}
