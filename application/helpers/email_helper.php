<?php
/**
 * GVV Gestion vol à voile
 * Copyright (C) 2011 Philippe Boissel & Frédéric Peignot
 *
 * Email Helper
 *
 * Helper functions for email validation, normalization, deduplication,
 * and export generation for the email lists management system.
 *
 * @package helpers
 * @see doc/design_notes/gestion_emails_design.md
 */

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Validate email address according to RFC 5322
 *
 * @param string $email Email address to validate
 * @return bool TRUE if valid, FALSE otherwise
 */
if (!function_exists('validate_email')) {
    function validate_email($email) {
        if (empty($email)) {
            return FALSE;
        }

        // Handle "Name <email@example.com>" format
        if (preg_match('/<(.+)>/', $email, $matches)) {
            $email = trim($matches[1]);
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== FALSE;
    }
}

/**
 * Extract the bare email address from a "Name <email>" string or a plain address.
 *
 * @param string $input Raw input (e.g. "Louis ADAMS <louis.adams@orange.fr>" or "a@b.com")
 * @return string Email address only, trimmed
 */
if (!function_exists('extract_email')) {
    function extract_email($input) {
        $input = trim($input);
        if (preg_match('/<([^>]+)>/', $input, $matches)) {
            return trim($matches[1]);
        }
        return $input;
    }
}

/**
 * Normalize email address: extract bare address, lowercase, trim.
 *
 * @param string $email Email address to normalize (accepts "Name <email>" format)
 * @return string Normalized email address
 */
if (!function_exists('normalize_email')) {
    function normalize_email($email) {
        if (empty($email)) {
            return '';
        }
        return strtolower(extract_email($email));
    }
}

/**
 * Deduplicate array of emails (case-insensitive)
 *
 * Accepts array of strings or array of associative arrays with 'email' key.
 * Returns deduplicated array in the same format as input.
 *
 * @param array $emails Array of email strings or arrays with 'email' key
 * @return array Deduplicated array
 */
if (!function_exists('deduplicate_emails')) {
    function deduplicate_emails($emails) {
        if (empty($emails)) {
            return array();
        }

        $seen = array();
        $result = array();
        $is_assoc = is_array($emails[0]);

        foreach ($emails as $item) {
            $email = $is_assoc ? (isset($item['email']) ? $item['email'] : '') : $item;

            if (empty($email)) {
                continue;
            }

            $normalized = normalize_email($email);

            if (!isset($seen[$normalized])) {
                $seen[$normalized] = TRUE;
                $result[] = $item;
            }
        }

        return $result;
    }
}

/**
 * Chunk emails into parts of specified size
 *
 * @param array $emails Array of emails
 * @param int $size Number of emails per chunk (default: 20)
 * @return array Array of chunks
 */
if (!function_exists('chunk_emails')) {
    function chunk_emails($emails, $size = 20) {
        if (empty($emails) || $size < 1) {
            return array();
        }
        return array_chunk($emails, $size);
    }
}

/**
 * Generate TXT export content
 *
 * @param array $emails Array of email strings or arrays with 'email' key
 * @param string $separator Separator between emails (default: ',')
 * @return string Email list as text
 */
if (!function_exists('generate_txt_export')) {
    function generate_txt_export($emails, $separator = ',') {
        if (empty($emails)) {
            return '';
        }

        $email_strings = array();
        $is_assoc = is_array($emails[0]);

        foreach ($emails as $item) {
            $email = $is_assoc ? (isset($item['email']) ? $item['email'] : '') : $item;
            if (!empty($email)) {
                $email_strings[] = $email;
            }
        }

        return implode($separator . ' ', $email_strings);
    }
}

/**
 * Generate Markdown export content
 *
 * @param array $list_data List metadata (name, description, created_at, etc.)
 * @param array $emails Array of email strings
 * @return string Markdown formatted content
 */
if (!function_exists('generate_markdown_export')) {
    function generate_markdown_export($list_data, $emails) {
        $md = "# " . (isset($list_data['name']) ? $list_data['name'] : 'Email List') . "\n\n";

        if (!empty($list_data['description'])) {
            $md .= $list_data['description'] . "\n\n";
        }

        $md .= "**Total:** " . count($emails) . " destinataire(s)\n\n";

        if (!empty($list_data['created_at'])) {
            $md .= "**Créé le:** " . $list_data['created_at'] . "\n\n";
        }

        if (!empty($list_data['updated_at'])) {
            $md .= "**Mis à jour le:** " . $list_data['updated_at'] . "\n\n";
        }

        $md .= "## Destinataires\n\n";

        if (empty($emails)) {
            $md .= "*Aucun destinataire*\n";
        } else {
            foreach ($emails as $email) {
                $md .= "- " . $email . "\n";
            }
        }

        return $md;
    }
}

/**
 * Generate mailto URL
 *
 * @param array $emails Array of email addresses
 * @param array $params Optional parameters (to/cc/bcc, subject, body, reply_to)
 * @return string|false mailto: URL or FALSE if too long
 */
if (!function_exists('generate_mailto')) {
    function generate_mailto($emails, $params = array()) {
        if (empty($emails)) {
            return 'mailto:';
        }

        $email_list = generate_txt_export($emails, ',');

        $field = isset($params['field']) ? $params['field'] : 'to';
        $subject = isset($params['subject']) ? $params['subject'] : '';
        $body = isset($params['body']) ? $params['body'] : '';
        $reply_to = isset($params['reply_to']) ? $params['reply_to'] : '';

        $url = 'mailto:';
        $query_params = array();

        if ($field === 'to') {
            $url .= $email_list;
        } elseif ($field === 'cc') {
            $query_params[] = 'cc=' . urlencode($email_list);
        } elseif ($field === 'bcc') {
            $query_params[] = 'bcc=' . urlencode($email_list);
        }

        if (!empty($subject)) {
            $query_params[] = 'subject=' . urlencode($subject);
        }

        if (!empty($body)) {
            $query_params[] = 'body=' . urlencode($body);
        }

        if (!empty($reply_to)) {
            $query_params[] = 'reply-to=' . urlencode($reply_to);
        }

        if (!empty($query_params)) {
            $url .= '?' . implode('&', $query_params);
        }

        // Check URL length (most browsers limit to ~2000 characters)
        if (strlen($url) > 2000) {
            return FALSE;
        }

        return $url;
    }
}

/**
 * Parse email string - Universal parser for all email input formats
 * Handles:
 * - Simple emails: test@example.com
 * - Named emails: John Doe <john@example.com>
 * - CSV format: email,name or email;name
 * - Multiple emails per line (comma or semicolon separated)
 * - Multiple lines
 *
 * @param string $content Text content with emails
 * @param array $options Options:
 *   - 'allow_csv' => bool - Try to detect and parse as CSV (default: true)
 *   - 'delimiter' => string - CSV delimiter if known (default: auto-detect)
 * @return array Array of parsed emails with metadata (email, name, valid, error, line)
 */
if (!function_exists('parse_email_string')) {
    function parse_email_string($content, $options = array()) {
        if (empty($content)) {
            return array();
        }

        $allow_csv = isset($options['allow_csv']) ? $options['allow_csv'] : true;
        $delimiter = isset($options['delimiter']) ? $options['delimiter'] : null;

        // Detect if content looks like CSV
        // CSV detection: Multiple lines with pattern "email,name" or "email;name"
        // NOT: Single line with comma-separated emails like "a@x.com, b@y.com, c@z.com"
        $is_csv = false;
        if ($allow_csv) {
            $lines = explode("\n", $content);
            $non_empty_lines = array();
            foreach ($lines as $line) {
                if (trim($line) !== '') {
                    $non_empty_lines[] = trim($line);
                }
            }
            $total_lines = count($non_empty_lines);

            // If single line, check if it's a list of comma-separated emails (not CSV)
            if ($total_lines === 1) {
                $line = $non_empty_lines[0];
                $delimiter = (strpos($line, ';') !== false) ? ';' : ',';
                $parts = explode($delimiter, $line);

                // If all parts look like emails, it's NOT CSV, it's a plain email list
                $email_count = 0;
                foreach ($parts as $part) {
                    $part = trim($part);
                    if (filter_var($part, FILTER_VALIDATE_EMAIL) !== FALSE ||
                        preg_match('/<(.+)>/', $part, $matches) && filter_var($matches[1], FILTER_VALIDATE_EMAIL)) {
                        $email_count++;
                    }
                }

                // If more than 50% of parts are valid emails, treat as email list, not CSV
                if ($email_count > count($parts) * 0.5) {
                    $is_csv = false;
                } else {
                    $is_csv = true; // Looks like CSV: email,name format
                }
            } else {
                // Multiple lines - use original detection logic
                $first_lines = array_slice($non_empty_lines, 0, 5);
                $csv_count = 0;

                foreach ($first_lines as $line) {
                    $line = trim($line);
                    // Check if line has delimiter AND is not "Name <email>" format
                    if ((strpos($line, ',') !== false || strpos($line, ';') !== false) &&
                        !preg_match('/^[^<>]+<[^>]+>$/', $line)) {
                        $csv_count++;
                    }
                }

                // If more than 60% of lines look like CSV, treat as CSV
                if (count($first_lines) > 0 && ($csv_count / count($first_lines)) > 0.6) {
                    $is_csv = true;
                }
            }
        }

        // If CSV detected, use CSV parser
        if ($is_csv) {
            // Auto-detect delimiter
            if ($delimiter === null) {
                $first_line = trim(explode("\n", $content)[0]);
                $delimiter = (substr_count($first_line, ';') > substr_count($first_line, ',')) ? ';' : ',';
            }

            $config = array(
                'delimiter' => $delimiter,
                'has_header' => false,
                'email_col' => -1  // Scan all columns for emails
            );

            return parse_csv_emails($content, $config);
        }

        // Otherwise use text parser
        return parse_text_emails($content);
    }
}

/**
 * Parse text file content for emails (one per line)
 *
 * @param string $content Text content
 * @return array Array of valid emails with metadata (email, valid, error)
 */
if (!function_exists('parse_text_emails')) {
    function parse_text_emails($content) {
        if (empty($content)) {
            return array();
        }

        $lines = explode("\n", $content);
        $result = array();

        foreach ($lines as $line_number => $line) {
            $line = trim($line);

            if (empty($line)) {
                continue;
            }

            // Handle "Name <email@example.com>" format (single email per line)
            if (preg_match('/^(.+?)\s*<(.+?)>$/', $line, $matches)) {
                $name = trim($matches[1]);
                $email = trim($matches[2]);
                $valid = validate_email($email);

                $result[] = array(
                    'email' => $email,
                    'name' => $name,
                    'normalized' => normalize_email($email),
                    'valid' => $valid,
                    'error' => $valid ? '' : 'Invalid email format: "' . $line . '"',
                    'line' => $line_number + 1
                );
                continue;
            }

            // Extract every email address found on the line
            preg_match_all('/([^\s@,;]+@[^\s@,;]+\.[^\s@,;]+)/', $line, $matches);
            $emails_in_line = $matches[1];

            if (empty($emails_in_line)) {
                // No recognizable email on the line - report it as invalid,
                // same as before (e.g. malformed address alone on a line)
                $valid = validate_email($line);
                $result[] = array(
                    'email' => $line,
                    'name' => '',
                    'normalized' => normalize_email($line),
                    'valid' => $valid,
                    'error' => $valid ? '' : 'Invalid email format: "' . $line . '"',
                    'line' => $line_number + 1
                );
                continue;
            }

            // Whatever remains on the line once every email is stripped out
            // is kept as informal info (name, phone number, etc.), shared by
            // all emails found on that line.
            $name = $line;
            foreach ($emails_in_line as $email) {
                $name = str_replace($email, '', $name);
            }
            $name = trim(preg_replace('/\s+/', ' ', preg_replace('/[,;]+/', ' ', $name)));

            foreach ($emails_in_line as $email_part) {
                $email = trim($email_part);
                $valid = validate_email($email);

                $result[] = array(
                    'email' => $email,
                    'name' => $name,
                    'normalized' => normalize_email($email),
                    'valid' => $valid,
                    'error' => $valid ? '' : 'Invalid email format: "' . $email_part . '"',
                    'line' => $line_number + 1
                );
            }
        }

        return $result;
    }
}

/**
 * Parse CSV content for emails
 *
 * @param string $content CSV content
 * @param array $config Configuration (email_col, name_col, firstname_col, has_header, delimiter)
 * @return array Array of parsed emails with metadata
 */
if (!function_exists('parse_csv_emails')) {
    function parse_csv_emails($content, $config = array()) {
        if (empty($content)) {
            return array();
        }

        $email_col = isset($config['email_col']) ? (int)$config['email_col'] : -1; // -1 means scan all columns
        $name_col = isset($config['name_col']) ? (int)$config['name_col'] : -1;
        $firstname_col = isset($config['firstname_col']) ? (int)$config['firstname_col'] : -1;
        $has_header = isset($config['has_header']) ? (bool)$config['has_header'] : TRUE;
        $delimiter = isset($config['delimiter']) ? $config['delimiter'] : ',';

        $lines = str_getcsv($content, "\n", '"', '\\');
        $result = array();
        $start_line = $has_header ? 1 : 0;

        for ($i = $start_line; $i < count($lines); $i++) {
            $row = str_getcsv($lines[$i], $delimiter, '"', '\\');

            if (empty($row)) {
                continue;
            }

            // If email_col is specified, use only that column
            if ($email_col >= 0) {
                if (count($row) <= $email_col) {
                    continue;
                }

                $email = trim($row[$email_col]);

                if (empty($email)) {
                    continue;
                }

                $name = '';
                $firstname = '';

                if ($name_col >= 0 && isset($row[$name_col])) {
                    $name = trim($row[$name_col]);
                }

                if ($firstname_col >= 0 && isset($row[$firstname_col])) {
                    $firstname = trim($row[$firstname_col]);
                }

                $display_name = trim($firstname . ' ' . $name);

                $valid = validate_email($email);

                $result[] = array(
                    'email' => $email,
                    'normalized' => normalize_email($email),
                    'name' => $name,
                    'firstname' => $firstname,
                    'display_name' => $display_name,
                    'valid' => $valid,
                    'error' => $valid ? '' : 'Invalid email format: "' . $email . '" (line ' . ($i + 1) . ')',
                    'line' => $i + 1
                );
            } else {
                // Scan all columns for email addresses
                foreach ($row as $col_index => $cell) {
                    $cell = trim($cell);
                    
                    if (empty($cell)) {
                        continue;
                    }

                    // Check if this cell contains a valid email
                    if (validate_email($cell)) {
                        // Keep every other non-empty cell on the row as informal
                        // info (name, phone number, or anything else the file
                        // carries), regardless of which column the email is in.
                        $other_cells = array();
                        foreach ($row as $other_index => $other_cell) {
                            if ($other_index === $col_index) {
                                continue;
                            }
                            $other_cell = trim($other_cell);
                            if ($other_cell !== '') {
                                $other_cells[] = $other_cell;
                            }
                        }
                        $display_name = trim(implode(' ', $other_cells));

                        // Best-effort firstname/name for callers relying on them
                        $firstname = (isset($row[0]) && trim($row[0]) !== $cell) ? trim($row[0]) : '';
                        $name = (isset($row[1]) && trim($row[1]) !== $cell) ? trim($row[1]) : '';

                        $result[] = array(
                            'email' => $cell,
                            'normalized' => normalize_email($cell),
                            'name' => $name,
                            'firstname' => $firstname,
                            'display_name' => $display_name,
                            'valid' => true,
                            'error' => '',
                            'line' => $i + 1
                        );
                    }
                }
            }
        }

        return $result;
    }
}

/**
 * Redirect email to test address if test_email is configured in program.php.
 * Returns the effective destination and prefixes the subject with the original address.
 *
 * @param string $to_email  Original recipient
 * @param string &$subject  Email subject (modified in place when redirected)
 * @return string           Effective recipient address
 */
if (!function_exists('default_email_sender')) {
    /**
     * Expéditeur par défaut des e-mails envoyés par GVV : e-mail du club, à défaut
     * identifiant SMTP, à défaut noreply@gvv.net ; nom du club, à défaut « GVV ».
     *
     * @return array (adresse, nom)
     */
    function default_email_sender() {
        $CI = &get_instance();
        $from = $CI->config->item('email_club');
        if (empty($from)) {
            $from = $CI->config->item('smtp_user');
            if (empty($from) && isset($CI->email) && !empty($CI->email->smtp_user)) {
                $from = $CI->email->smtp_user;
            }
        }
        if (empty($from) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $from = 'noreply@gvv.net';
        }
        $name = $CI->config->item('nom_club');
        return array($from, empty($name) ? 'GVV' : $name);
    }
}

if (!function_exists('test_intercept_email')) {
    function test_intercept_email($to_email, &$subject) {
        $CI =& get_instance();
        $test_email = $CI->config->item('test_email');
        if (empty($test_email)) {
            return $to_email;
        }
        $subject = '[TEST → ' . $to_email . '] ' . $subject;
        gvv_info("TEST INTERCEPT email: $to_email → $test_email");
        return $test_email;
    }
}

/**
 * Redirect SMS to test phone number if test_phone is configured in program.php.
 *
 * @param string $phone  Original phone number
 * @return string        Effective phone number
 */
if (!function_exists('test_intercept_phone')) {
    function test_intercept_phone($phone) {
        $CI =& get_instance();
        $test_phone = $CI->config->item('test_phone');
        if (empty($test_phone)) {
            return $phone;
        }
        gvv_info("TEST INTERCEPT SMS: $phone → $test_phone");
        return $test_phone;
    }
}

/**
 * Detect duplicate emails in a list
 *
 * @param array $new_emails New emails to check
 * @param array $existing_emails Existing emails to compare against
 * @return array Array of duplicates with details
 */
if (!function_exists('detect_duplicates')) {
    function detect_duplicates($new_emails, $existing_emails) {
        $duplicates = array();
        $existing_normalized = array();

        // Build normalized map of existing emails
        foreach ($existing_emails as $existing) {
            $email = is_array($existing) ? (isset($existing['email']) ? $existing['email'] : '') : $existing;
            if (!empty($email)) {
                $existing_normalized[normalize_email($email)] = $email;
            }
        }

        // Check for duplicates in new emails
        foreach ($new_emails as $new) {
            $email = is_array($new) ? (isset($new['email']) ? $new['email'] : '') : $new;
            if (empty($email)) {
                continue;
            }

            $normalized = normalize_email($email);

            if (isset($existing_normalized[$normalized])) {
                $duplicates[] = array(
                    'new_email' => $email,
                    'existing_email' => $existing_normalized[$normalized],
                    'normalized' => $normalized
                );
            }
        }

        return $duplicates;
    }
}
