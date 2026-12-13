
# Supprime l'ancien message de version
git checkout -- application/config/version.php

if ! PULL_OUTPUT=$(git pull 2>&1); then
    # Restaure le fichier de version correspondant au commit réellement installé
    bin/git_version.sh
    echo "$PULL_OUTPUT"
    echo ""
    echo "ERREUR : la mise à jour a échoué, GVV reste au commit $(git rev-parse --short HEAD)."
    echo "Corrigez les fichiers locaux cités ci-dessus puis relancez le script."
    exit 1
fi
echo "$PULL_OUTPUT"

bin/git_version.sh
echo "" >> installed.txt
git log --stat -n 1 >> installed.txt
cat installed.txt

COMMIT=$(git rev-parse --short HEAD)
DATE=$(git log -1 --format=%cd --date=format:"%d/%m/%Y %H:%M:%S")
COMMIT_MESSAGE=$(git log -1 --format=%s)
echo "<?php
defined('BASEPATH') OR exit('No direct script access allowed');
\$config['commit'] = '$COMMIT';
\$config['commit_date'] = '$DATE';
\$config['commit_message'] = \"$COMMIT_MESSAGE\";
" > application/config/version.php
