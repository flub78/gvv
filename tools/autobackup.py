#!/usr/bin/python
# coding: utf8

# Script pour réaliser une sauvegarde périodique d'une base mysql
#    * typiquement lancé par un cron job
#    * garde un journal des sauvegarde
#   * les noms de sauvegarde incluent les dates et numéro de version de la base
#   * Efface les anciennes sauvegardes en en gardant un nombre limité


import time
import os
import os.path
import glob
import calendar
import subprocess
import tempfile
import MySQLdb    # apt-get install python-mysqldb

from gvv_paths import gvv_path

# configuration : emplacement donné par GVV (php index.php paths backups),
# selon application/config/paths.php ; BACKUP_DIR reste prioritaire
backup_dir = gvv_path('backups', 'BACKUP_DIR') + os.sep
database = os.environ.get('DB_NAME', 'ci3')
user = os.environ.get('DB_USER', 'ci3')
password = os.environ.get('DB_PASSWORD', 'ci3')
host = os.environ.get('DB_HOST', 'localhost')

# fin de configuration
logfile = backup_dir + 'logfile.txt'

# Vérifie l'existance du répertoire et crée le s'il le faut
os.makedirs(backup_dir, exist_ok=True)

# version de la base de donnees
# A supprimer pour utilisation non OCdeIgniter
con = MySQLdb.connect(host=host, user=user, passwd=password, db=database)
con.query("SELECT * FROM migrations")
result = con.use_result()
migration=result.fetch_row()[0][0]
#print("migration="+str(migration) + '|')
con.close

current_time = time          
now = current_time.strftime("%H:%M:%S %d/%m/%Y")
backup_basename = database + "_backup_" + current_time.strftime("%Y%m%d_%H%M%S")
backup_basename += '_migration_' + str(migration)

zipname = backup_dir + backup_basename + ".zip"
backup_script = backup_dir + backup_basename + '.sql'

# utilitaires

# Enregistrement dans le fichier journal
def log(logmsg):
    with open(logfile, 'a') as file:
        file.write(logmsg)    
        print (logmsg)
    
# sauvegarde la base

# Le mot de passe passe par un fichier d'options lisible par le seul
# utilisateur courant : il n'apparaît ni dans la liste des processus (ps) ni
# dans la sortie du script (journal de cron)
def mysql_options_file():
    fd, path = tempfile.mkstemp(prefix='gvv_mysqldump_', suffix='.cnf')
    with os.fdopen(fd, 'w') as file:
        file.write('[client]\n')
        file.write('password="' + password.replace('\\', '\\\\').replace('"', '\\"') + '"\n')
    return path

options_file = mysql_options_file()
cmd = ["mysqldump", "--defaults-extra-file=" + options_file,
       "--host=" + host, "--user=" + user,
       "--default-character-set=utf8", "--no-tablespaces", database]
print(" ".join(c for c in cmd if not c.startswith("--defaults-extra-file=")) + " > " + backup_script)
try:
    with open(backup_script, 'w') as out:
        subprocess.run(cmd, stdout=out)
finally:
    os.remove(options_file)

# Change to backup directory and zip only the filename (not the full path)
original_dir = os.getcwd()
os.chdir(backup_dir)
sql_filename = backup_basename + '.sql'
zip_filename = backup_basename + ".zip"

cmd = "zip " + zip_filename + " " + sql_filename

print(cmd)
os.system(cmd)

# Return to original directory
os.chdir(original_dir)

# Supprime les fichiers temporaires
os.remove(backup_script)

# Vérifie l'existence de la sauvegarde
if (os.path.getsize(zipname) > 100):
    log(now + ": Backup " + backup_basename + " successful\n") 
else:
    log(now + ": Backup " + backup_basename + " failed\n") 

# Ne garde que certaines sauvegarde pour sauver de la place
# On utilise la liste des sauvegardes triées par date de création
files = filter(os.path.isfile, glob.glob(backup_dir + database + "*.zip"))
files = list(files)
files.sort(key=lambda x: os.path.getmtime(x),reverse=True)

day = 3600 * 24
week = 7 * day
month = 30 * day
year = 365 * day

age_previous = -10 * year

for file in files:
    # On regarde l'age du fichier
    age = current_time.time() - os.path.getmtime(file)
    # print("file=", file, "age=", age)

    # On garde le plus récent 
    if age < week:
        limit = day
    elif age < month:
        limit = week
    elif age < year:
        limit = month
    else:
        limit = year
    # print("age=", age, ", limit= ", limit, ", file=", file)
    
    since = age - age_previous
    if (since < limit * 0.95):
        msg = current_time.strftime("%H:%M:%S %d/%m/%Y")
        msg += ' age=' + str(age)
        msg += " " + str(since) + " since previous"
        msg += " deleting " + file + "\n"
        log(msg)
        os.remove(file)
        
    age_previous = age
    