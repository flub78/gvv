"""
Emplacements des fichiers du club pour les scripts de production.

Les scripts ne calculent plus eux-mêmes où sont les fichiers : ils le
demandent à GVV (php index.php paths <type>), qui répond selon
application/config/paths.php (conception multi-clubs détaillée §1.6 phase 5).
Une variable d'environnement explicite reste prioritaire.

Variable facultative : GVV_PHP, exécutable PHP (défaut : php). GVV démarre
comme pour une page : le PHP choisi doit pouvoir joindre la base.
"""
import os
import subprocess
import sys

CODE_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def gvv_path(file_type, env_var=None):
    """Racine d'un type de fichiers (sans / final).

    env_var : variable d'environnement prioritaire si elle est définie.
    Arrête le script si GVV ne peut pas répondre : écrire au mauvais endroit
    serait pire que ne rien faire.
    """
    if env_var and os.environ.get(env_var):
        return os.environ[env_var].rstrip(os.sep)
    php = os.environ.get('GVV_PHP', 'php')
    try:
        result = subprocess.run([php, 'index.php', 'paths', file_type], cwd=CODE_ROOT,
                                capture_output=True, text=True, timeout=60)
    except OSError as e:
        sys.exit("Emplacement des fichiers '%s' inconnu : %s introuvable (%s)" % (file_type, php, e))
    path = result.stdout.strip()
    if result.returncode != 0 or not path.startswith('/'):
        sys.exit("Emplacement des fichiers '%s' inconnu : %s index.php paths %s a répondu %r (code %d) %s\n"
                 "GVV doit pouvoir démarrer, base comprise ; GVV_PHP désigne un autre PHP "
                 "(par exemple GVV_PHP=/usr/bin/php8.4)."
                 % (file_type, php, file_type, path, result.returncode, result.stderr.strip()))
    return path
