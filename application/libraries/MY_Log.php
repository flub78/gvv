<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');
/**
 * CodeIgniter
 *
 * An open source application development framework for PHP 5.1.6 or newer
 *
 * @package		CodeIgniter
 * @author		ExpressionEngine Dev Team
 * @copyright	Copyright (c) 2008 - 2011, EllisLab, Inc.
 * @license		http://codeigniter.com/user_guide/license.html
 * @link		http://codeigniter.com
 * @since		Version 1.0
 * @filesource
 */

// ------------------------------------------------------------------------

/**
 * Logging Class
 *
 * @package		CodeIgniter
 * @subpackage	Libraries
 * @category	Logging
 * @author		ExpressionEngine Dev Team
 * @link		http://codeigniter.com/user_guide/general/errors.html
 * 
 * Additionals services mostly test oriented.
 * 
 * It is convenient for a test to check the latest log entries.
 * 
 */
class MY_Log extends CI_Log {

	/**
	 * Constructor
	 *
	 * Keep CI2 scalar threshold behavior while redefining level order to:
	 * ERROR (1), INFO (2), DEBUG (3), ALL (4)
	 */
	public function __construct()
	{
		parent::__construct();

		// Sans log_path explicite, les journaux vont dans le répertoire du
		// type « logs » du stockage centralisé (application/logs/ en mode
		// historique). config.php n'étant pas versionné, c'est ici que le
		// choix est fait.
		$config =& get_config();
		if (empty($config['log_path'])) {
			require_once APPPATH . 'libraries/Gvv_storage.php';
			$this->_log_path = Gvv_storage::chemin('logs');
			$this->_enabled = is_dir($this->_log_path) && is_really_writable($this->_log_path);
		}

		$this->_levels = array(
			'ERROR' => 1,
			'INFO' => 2,
			'DEBUG' => 3,
			'ALL' => 4,
		);
	}


	// --------------------------------------------------------------------

	/**
	 * Name of the current log file
	 *
	 */
	public function log_file()
	{
		$filepath = $this->_log_path.'log-'.date('Y-m-d').'.php';

		if ( ! file_exists($filepath))
		{
			return false;
		} else {
			return $filepath;
		}
	}
	
	/**
	 * 
	 * @return the current size of the log file
	 */
	public function log_file_size () {
		clearstatcache();
		return filesize ($this->log_file());
	}
	
	/**
	 * Return the last lines that match a pattern in the log
	 * @param unknown $pattern
	 * @param $level = "DEBUG" | "INFO" | "ERROR"
	 */
	public function last_lines ($pattern = "", $level = "") {
		
		$log = file_get_contents($this->log_file());
		
		$lines = explode("\n", $log);
		$matching = preg_grep("/{$pattern}/", $lines);
		if ($level != "") {
			$matching = preg_grep("/^{$level}/", $matching);
		}
		
		return $matching;		
	}
	
	/**
	 * Return the last lines that match a pattern in the log
	 * @param unknown $pattern
	 * @param $level = "DEBUG" | "INFO" | "ERROR"
	 */
	public function count_lines ($pattern = "", $level = "") {

		return count($this->last_lines($pattern, $level));
	}

	// --------------------------------------------------------------------

	/**
	 * Write Log File
	 *
	 * Override parent to suppress chmod() warnings when the log file is
	 * owned by a different OS user (e.g. file created by CLI/PHPUnit as
	 * 'frederic', then written by the web server as 'www-data').
	 * The @chmod() in CI_Log already suppresses the PHP warning, but
	 * CI2's custom error handler still catches and logs it.  Replacing
	 * the call with is_writable() + chmod() only when we are the owner
	 * avoids the spurious ERROR entry entirely.
	 */
	public function write_log($level = 'error', $msg = '', $php_error = FALSE)
	{
		// Temporarily suppress E_WARNING so the chmod() call inside the
		// parent cannot be caught by CI's error handler.
		$prev = error_reporting(error_reporting() & ~E_WARNING);
		$result = parent::write_log($level, $msg, $php_error);
		error_reporting($prev);
		return $result;
	}

}
// END Log Class

/* End of file MY_Log.php */
/* Location: ./application/libraries/MY_Log.php */