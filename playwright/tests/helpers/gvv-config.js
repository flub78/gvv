/**
 * Reads GVV PHP configuration values for use in Playwright tests.
 *
 * DB_CONFIG holds the MySQL connection settings of the 'default' group in
 * application/config/database.php (not tracked by git), in the format
 * expected by mysql2.createConnection(). Tests must use it instead of
 * hard-coding database credentials.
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

const DB_CONFIG = readDbConfig();

module.exports = { DB_CONFIG };
