/**
 * Reads GVV PHP configuration values for use in Playwright tests.
 *
 * DB_CONFIG holds the MySQL connection settings of the tested club, in the
 * format expected by mysql2.createConnection(): in shared hosting, the
 * database declared for the club (clubs/<club>/club_plateforme.php) ;
 * otherwise the 'default' group of application/config/database.php. Both
 * files are not tracked by git. Tests must use it instead of hard-coding
 * database credentials.
 */

const fs = require('fs');
const path = require('path');

const databasePath = path.resolve(__dirname, '../../../application/config/database.php');

function readDbConfig() {
  const content = fs.readFileSync(databasePath, 'utf8');
  const value = (key) => {
    const re = new RegExp("^\\s*\\$db\\['default'\\]\\['" + key + "'\\]\\s*=\\s*'([^']*)'\\s*;", 'm');
    const match = content.match(re);
    if (!match) {
      throw new Error(`$db['default']['${key}'] not found in ${databasePath}`);
    }
    return match[1];
  };
  return {
    host: value('hostname'),
    user: value('username'),
    password: value('password'),
    database: value('database'),
  };
}

/** Base du club testé en hébergement commun, sinon celle de database.php */
function testedDbConfig() {
  const { testedClubDeclaration } = require('./gvvPaths');
  const d = testedClubDeclaration();
  if (!d) {
    return readDbConfig();
  }
  return {
    host: d.base.hostname,
    user: d.base.username,
    password: d.base.password,
    database: d.base.database,
  };
}

const DB_CONFIG = testedDbConfig();

// Pour relever des lignes puis les remettre telles quelles : les dates
// restent des chaînes, sans quoi une date nulle (0000-00-00) reviendrait NULL
const DB_CONFIG_EXACT = { ...DB_CONFIG, dateStrings: true };

module.exports = { DB_CONFIG, DB_CONFIG_EXACT };
