<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Forms renderer library
 *
 * Prepares dynamic field definitions for public rendering and generates
 * interactive widgets (e.g. signature) from declarative HTML attributes.
 */
class Forms_renderer {

    /** Signature dessinée : 2 Mo en base64, 5000 pixels de côté */
    const SIGNATURE_MAX_BASE64 = 2097152;
    const SIGNATURE_MAX_PIXELS = 5000;

    private static $signature_assets_emitted  = false;
    private static $subform_assets_emitted    = false;
    private static $validation_script_emitted = false;

    /**
     * Scopes a form's custom CSS to $scope_class so it can no longer leak
     * onto the rest of the GVV page (e.g. a bare `.header` or `input` rule
     * meant for the form otherwise also matches GVV's own header/menu).
     *
     * `body`/`html`/`:root` selectors become the scope class itself.
     * Selectors combined with `:has(<scope class>)` are left untouched: this
     * is the deliberate escape hatch a form uses to reach its own Bootstrap
     * wrapper (`.card`, `.container`) from the outside, e.g. for a full-page
     * print layout — see doc/design_notes/formulaires_css_isolation_design.md.
     */
    public function scope_css($css, $scope_class) {
        $css = (string) $css;
        if (trim($css) === '') {
            return $css;
        }

        $classes = preg_split('/\s+/', trim((string) $scope_class), -1, PREG_SPLIT_NO_EMPTY);
        if (empty($classes)) {
            return $css;
        }
        $scope_selector = '.' . implode('.', $classes);

        // Strip comments first so they can't confuse brace/selector matching.
        $css = preg_replace('#/\*.*?\*/#s', '', $css);

        return $this->_scope_css_blocks($css, $scope_selector);
    }

    private function _scope_css_blocks($css, $scope_selector) {
        $result = '';
        $len    = strlen($css);
        $i      = 0;

        while ($i < $len) {
            // Pass through statements with no block body (@import, @charset).
            if (preg_match('/\G\s*@(import|charset)\b[^;{}]*;/i', $css, $m, 0, $i)) {
                $result .= $m[0];
                $i += strlen($m[0]);
                continue;
            }

            $brace_pos = strpos($css, '{', $i);
            if ($brace_pos === false) {
                $result .= substr($css, $i);
                break;
            }

            $close_pos = $this->_find_matching_brace($css, $brace_pos);
            if ($close_pos === false) {
                $result .= substr($css, $i);
                break;
            }

            $selector_part = substr($css, $i, $brace_pos - $i);
            $body          = substr($css, $brace_pos + 1, $close_pos - $brace_pos - 1);
            $trimmed       = trim($selector_part);

            if ($trimmed !== '' && $trimmed[0] === '@') {
                if (preg_match('/^@(media|supports)\b/i', $trimmed)) {
                    // Recurse: prefix the selectors declared inside the block.
                    $result .= $selector_part . '{' . $this->_scope_css_blocks($body, $scope_selector) . '}';
                } else {
                    // @keyframes / @font-face / @page: no DOM selector to scope.
                    $result .= $selector_part . '{' . $body . '}';
                }
            } else {
                $result .= $this->_scope_selector_list($selector_part, $scope_selector) . '{' . $body . '}';
            }

            $i = $close_pos + 1;
        }

        return $result;
    }

    private function _find_matching_brace($css, $open_pos) {
        $depth = 0;
        $len   = strlen($css);
        for ($j = $open_pos; $j < $len; $j++) {
            if ($css[$j] === '{') {
                $depth++;
            } elseif ($css[$j] === '}') {
                $depth--;
                if ($depth === 0) {
                    return $j;
                }
            }
        }
        return false;
    }

    private function _scope_selector_list($selector_part, $scope_selector) {
        $scoped = array();
        foreach ($this->_split_selectors($selector_part) as $selector) {
            $selector = trim($selector);
            if ($selector === '') {
                continue;
            }
            if (preg_match('/^(body|html|:root)$/i', $selector)) {
                $scoped[] = $scope_selector;
            } elseif (strpos($selector, ':has(') !== false && strpos($selector, $scope_selector) !== false) {
                $scoped[] = $selector;
            } elseif (strpos($selector, $scope_selector) === 0) {
                $scoped[] = $selector;
            } else {
                $scoped[] = $scope_selector . ' ' . $selector;
            }
        }
        return implode(', ', $scoped) . ' ';
    }

    private function _split_selectors($selector_part) {
        $selectors = array();
        $current   = '';
        $depth     = 0;
        $len       = strlen($selector_part);

        for ($i = 0; $i < $len; $i++) {
            $ch = $selector_part[$i];
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            }
            if ($ch === ',' && $depth === 0) {
                $selectors[] = $current;
                $current = '';
            } else {
                $current .= $ch;
            }
        }
        if (trim($current) !== '') {
            $selectors[] = $current;
        }

        return $selectors;
    }

    /**
     * Rewrites <img src="..."> values written as a plain relative path
     * (never a route URL) into the actual serving route — `images/{file}`
     * for images specific to this form, `.commun/images/{file}` for images
     * shared across forms. This is what keeps a form's stored page directly
     * openable in a browser (`file://`) or an editor, and portable across
     * GVV installations (no domain ever baked into the stored file) — see
     * "Ressources locales et partagées" in the design notes. Absolute URLs
     * (`http(s)://`), root-relative URLs (`/...`) and `data:` URIs are left
     * untouched.
     */
    public function rewrite_local_image_urls($html, $code) {
        $html = (string) $html;
        if (strpos($html, '<img') === false) {
            return $html;
        }

        $rewrite_src = function ($src) use ($code) {
            if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|/)#i', $src)) {
                // Absolute URL (any scheme, incl. data:), protocol-relative, or
                // root-relative — already resolvable as-is, leave untouched.
                return $src;
            }
            if (strpos($src, '.commun/images/') === 0) {
                $filename = substr($src, strlen('.commun/images/'));
                return site_url('forms_public/shared_image/' . $filename);
            }
            if (strpos($src, 'images/') === 0) {
                $filename = substr($src, strlen('images/'));
                return site_url('forms_public/image/' . $code . '/' . $filename);
            }
            return $src;
        };

        $html = preg_replace_callback(
            '/(<img\b[^>]*\bsrc=")([^"]+)(")/i',
            function ($m) use ($rewrite_src) {
                return $m[1] . $rewrite_src($m[2]) . $m[3];
            },
            $html
        );
        $html = preg_replace_callback(
            "/(<img\\b[^>]*\\bsrc=')([^']+)(')/i",
            function ($m) use ($rewrite_src) {
                return $m[1] . $rewrite_src($m[2]) . $m[3];
            },
            $html
        );

        return $html;
    }

    /**
     * Marks required fields with a red asterisk at render time, so the
     * stored file itself stays plain HTML (no GVV-specific markup baked in —
     * same rewrite-only rationale as rewrite_local_image_urls()).
     *
     * Only handles the `<label for="x">...</label>` / `<input id="x" required>`
     * pairing (covers every current form: text/date/tel/email fields, and
     * checkboxes whose wrapping <label> also carries a matching `for`). Forms
     * that reference fields by `name` only (no `id`) or that already mark
     * required fields by hand (e.g. a manual `text-danger` span) are left
     * untouched — nothing to pair against, or already handled.
     *
     * Signature/subform widgets are not handled here: render_signature_widget()/
     * the subform widget renderer already append the same `text-danger` marker
     * from their own `required` flag.
     */
    public function inject_required_markers($html) {
        $html = (string) $html;
        if (stripos($html, 'required') === false || stripos($html, '<label') === false) {
            return $html;
        }

        $required_ids = array();
        preg_match_all('/<(?:input|select|textarea)\b([^>]*)>/is', $html, $field_matches);
        foreach ($field_matches[1] as $attrs) {
            if (preg_match('/\brequired\b/i', $attrs) && preg_match('/\bid=["\']([^"\']+)["\']/', $attrs, $idm)) {
                $required_ids[$idm[1]] = true;
            }
        }
        if (empty($required_ids)) {
            return $html;
        }

        $result = preg_replace_callback(
            '/<label\b([^>]*)>(.*?)<\/label>/is',
            function ($m) use ($required_ids) {
                if (!preg_match('/\bfor=["\']([^"\']+)["\']/', $m[1], $fm) || !isset($required_ids[$fm[1]])) {
                    return $m[0];
                }
                if (stripos($m[2], 'text-danger') !== false) {
                    return $m[0]; // already marked by hand, avoid a duplicate star
                }
                return '<label' . $m[1] . '>' . $m[2] . ' <span class="text-danger">*</span></label>';
            },
            $html
        );

        return ($result !== null) ? $result : $html;
    }

    /**
     * Rewrites the `.commun/style.css` reference in a form's own style.css
     * (`@import url(".commun/style.css");`) into the actual serving route —
     * same rationale as rewrite_local_image_urls(). Left as a plain string
     * replacement (not scoped to @import syntax) since `.commun/style.css`
     * is specific enough not to collide with anything else in a CSS file.
     */
    public function rewrite_shared_css_import($css) {
        $css = (string) $css;
        if (strpos($css, '.commun/style.css') === false) {
            return $css;
        }
        return str_replace('.commun/style.css', site_url('forms_public/shared_css'), $css);
    }

    public function normalize_fields_for_view(array $fields, array $old_values = array()) {
        $normalized = array();

        foreach ($fields as $field) {
            $name = isset($field['name']) ? (string) $field['name'] : '';
            $type = isset($field['field_type']) ? (string) $field['field_type'] : 'text';

            $options = array();
            if (!empty($field['options_json'])) {
                $decoded = json_decode($field['options_json'], true);
                if (is_array($decoded)) {
                    $options = array_values($decoded);
                }
            }

            $old = array_key_exists($name, $old_values) ? $old_values[$name] : '';
            if ($type === 'checkbox') {
                $old = is_array($old) ? $old : array();
            }

            $html_type = 'text';
            if (in_array($type, array('email', 'date', 'number', 'file'), true)) {
                $html_type = $type;
            }

            $normalized[] = array(
                'id'         => $name,
                'name'       => $name,
                'type'       => $type,
                'label'      => isset($field['label']) ? $field['label'] : '',
                'required'   => !empty($field['is_required']),
                'options'    => $options,
                'old_value'  => $old,
                'html_type'  => $html_type,
            );
        }

        return $normalized;
    }

    /**
     * Repopulate native HTML form fields from a previous submission's values.
     *
     * Used when server-side validation fails: the controller saves submitted values
     * as flashdata, and on re-display this method injects them back into the HTML so
     * the user does not lose what they typed.
     *
     * $fields:     array of field records (each with 'name', 'field_type')
     * $old_values: field_name => submitted_value (as stored by the submit() controller)
     *
     * Handles: text/email/date/number inputs, select (single), textarea,
     *          checkbox groups, radio groups.  Skips file and signature fields.
     */
    public function repopulate_html_fields($html, array $fields, array $old_values) {
        if (empty($old_values)) {
            return $html;
        }

        // Build field_name => {value, type} map
        $map = array();
        foreach ($fields as $field) {
            $name = (string) $field['name'];
            $type = isset($field['field_type']) ? (string) $field['field_type'] : 'text';
            if ($name === '' || !array_key_exists($name, $old_values)) {
                continue;
            }
            // Skip fields that cannot or need not be repopulated
            if (in_array($type, array('file', 'signature'), true)) {
                continue;
            }
            $map[$name] = array('value' => $old_values[$name], 'type' => $type);
        }

        if (empty($map)) {
            return $html;
        }

        // --- <input> elements ---
        $html = preg_replace_callback(
            '/<input(\s[^>]*)>/is',
            function ($m) use ($map) {
                $attrs = $m[1];
                if (!preg_match('/\bname=["\']([^"\']+)["\']/', $attrs, $nm)) {
                    return $m[0];
                }
                $name = $nm[1];
                if (!isset($map[$name])) {
                    return $m[0];
                }

                $value      = $map[$name]['value'];
                $input_type = 'text';
                if (preg_match('/\btype=["\']([^"\']+)["\']/', $attrs, $tm)) {
                    $input_type = strtolower($tm[1]);
                }

                if (in_array($input_type, array('hidden', 'file', 'submit', 'reset', 'button'), true)) {
                    return $m[0];
                }

                if ($input_type === 'checkbox') {
                    $checkbox_val = '';
                    if (preg_match('/\bvalue=["\']([^"\']*)["\']/', $attrs, $vm)) {
                        $checkbox_val = $vm[1];
                    }
                    $clean = preg_replace('/\s+checked(?:=["\'][^"\']*["\'])?/i', '', $attrs);

                    if (is_array($value)) {
                        // Multiple checkboxes sharing one name (checkbox group): $value
                        // holds the list of checked option values.
                        $checked_values = array_map('strval', $value);
                        $is_checked = in_array($checkbox_val, $checked_values, true);
                    } else {
                        // Single checkbox (the common case — see
                        // Forms_admin::_old_values_from_submission_values()): the browser
                        // submits its value= (or "on" if unset) when checked, nothing when
                        // not, so any non-empty stored value means "was checked".
                        $is_checked = ((string) $value !== '');
                    }

                    if ($is_checked) {
                        $clean .= ' checked';
                    }
                    return '<input' . $clean . '>';
                }

                if ($input_type === 'radio') {
                    $radio_val = '';
                    if (preg_match('/\bvalue=["\']([^"\']*)["\']/', $attrs, $vm)) {
                        $radio_val = $vm[1];
                    }
                    $clean = preg_replace('/\s+checked(?:=["\'][^"\']*["\'])?/i', '', $attrs);
                    if ((string) $value === $radio_val) {
                        $clean .= ' checked';
                    }
                    return '<input' . $clean . '>';
                }

                // text / email / date / number / tel / …
                $clean = preg_replace('/\s+value=["\'][^"\']*["\']/', '', $attrs);
                $esc   = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
                return '<input' . $clean . ' value="' . $esc . '">';
            },
            $html
        );

        // --- <select> elements ---
        foreach ($map as $field_name => $entry) {
            if ($entry['type'] !== 'select') {
                continue;
            }
            $selected_val = (string) $entry['value'];
            $html = preg_replace_callback(
                '/<select(\s[^>]*)>(.*?)<\/select>/is',
                function ($m) use ($field_name, $selected_val) {
                    if (!preg_match('/\bname=["\']' . preg_quote($field_name, '/') . '["\']/', $m[1])) {
                        return $m[0];
                    }
                    $inner = preg_replace_callback(
                        '/<option(\s[^>]*)>/is',
                        function ($om) use ($selected_val) {
                            $oattrs  = $om[1];
                            $opt_val = '';
                            if (preg_match('/\bvalue=["\']([^"\']*)["\']/', $oattrs, $vm)) {
                                $opt_val = $vm[1];
                            }
                            $clean = preg_replace('/\s+selected(?:=["\'][^"\']*["\'])?/i', '', $oattrs);
                            if ($opt_val === $selected_val) {
                                $clean .= ' selected';
                            }
                            return '<option' . $clean . '>';
                        },
                        $m[2]
                    );
                    return '<select' . $m[1] . '>' . $inner . '</select>';
                },
                $html
            );
        }

        // --- <textarea> elements ---
        $html = preg_replace_callback(
            '/<textarea(\s[^>]*)>(.*?)<\/textarea>/is',
            function ($m) use ($map) {
                $attrs = $m[1];
                if (!preg_match('/\bname=["\']([^"\']+)["\']/', $attrs, $nm)) {
                    return $m[0];
                }
                $name = $nm[1];
                if (!isset($map[$name])) {
                    return $m[0];
                }
                $esc = htmlspecialchars((string) $map[$name]['value'], ENT_QUOTES, 'UTF-8');
                return '<textarea' . $attrs . '>' . $esc . '</textarea>';
            },
            $html
        );

        return $html;
    }

    /**
     * Submission-edit mode only (Forms_admin::submission_edit()): show what was already
     * uploaded next to each native <input type="file"> and make clear that leaving it
     * empty keeps the existing file — Forms_admin::submission_edit_submit() only replaces
     * a file when a new one is actually posted.
     *
     * $existing_files_by_name: field_name => ['original_name' => ..., 'preview_url' => ...]
     */
    public function inject_existing_file_hints($html, array $existing_files_by_name) {
        if (empty($existing_files_by_name)) {
            return $html;
        }

        return preg_replace_callback(
            '/<input(\s[^>]*\btype=["\']file["\'][^>]*)>/is',
            function ($m) use ($existing_files_by_name) {
                $attrs = $m[1];
                if (!preg_match('/\bname=["\']([^"\']+)["\']/', $attrs, $nm)) {
                    return $m[0];
                }
                $name = $nm[1];
                if (!isset($existing_files_by_name[$name])) {
                    return $m[0];
                }

                $existing = $existing_files_by_name[$name];
                $original_name = htmlspecialchars((string) $existing['original_name'], ENT_QUOTES, 'UTF-8');
                $preview_url   = htmlspecialchars((string) $existing['preview_url'], ENT_QUOTES, 'UTF-8');

                $hint = '<div class="form-text gvv-existing-file-hint">'
                      . 'Fichier actuel : <a href="' . $preview_url . '" target="_blank">' . $original_name . '</a>'
                      . ' — laissez ce champ vide pour le conserver.'
                      . '</div>';

                return $m[0] . $hint;
            },
            $html
        );
    }

    /**
     * Inject prefill values into HTML fields by name (Mechanism B — URL params).
     *
     * $name_value_map : field_name => string value to inject
     * $lock_names     : list of field names to mark readonly
     *
     * Priority is lower than repopulate_html_fields (validation-error re-display),
     * so this must be called BEFORE repopulate_html_fields.
     */
    public function inject_prefill_by_name($html, array $name_value_map, array $lock_names = array()) {
        if (empty($name_value_map)) {
            return $html;
        }

        $lock_set = array_flip($lock_names);

        // --- <input> ---
        $html = preg_replace_callback(
            '/<input(\s[^>]*)>/is',
            function ($m) use ($name_value_map, $lock_set) {
                $attrs = $m[1];
                if (!preg_match('/\bname=["\']([^"\']+)["\']/', $attrs, $nm)) return $m[0];
                $name = $nm[1];
                if (!array_key_exists($name, $name_value_map)) return $m[0];

                $input_type = 'text';
                if (preg_match('/\btype=["\']([^"\']+)["\']/', $attrs, $tm)) {
                    $input_type = strtolower($tm[1]);
                }
                if (in_array($input_type, array('hidden', 'file', 'submit', 'reset', 'button'), true)) return $m[0];

                $value  = $name_value_map[$name];
                $locked = isset($lock_set[$name]);

                if ($input_type === 'checkbox') {
                    $checkbox_val = '';
                    if (preg_match('/\bvalue=["\']([^"\']*)["\']/', $attrs, $vm)) $checkbox_val = $vm[1];
                    $clean = preg_replace('/\s+checked(?:=["\'][^"\']*["\'])?/i', '', $attrs);
                    if ((string) $value === $checkbox_val) $clean .= ' checked';
                    if ($locked) $clean .= ' readonly';
                    return '<input' . $clean . '>';
                }

                if ($input_type === 'radio') {
                    $radio_val = '';
                    if (preg_match('/\bvalue=["\']([^"\']*)["\']/', $attrs, $vm)) $radio_val = $vm[1];
                    $clean = preg_replace('/\s+checked(?:=["\'][^"\']*["\'])?/i', '', $attrs);
                    if ((string) $value === $radio_val) $clean .= ' checked';
                    if ($locked) $clean .= ' readonly';
                    return '<input' . $clean . '>';
                }

                $clean = preg_replace('/\s+value=["\'][^"\']*["\']/', '', $attrs);
                if ($locked) {
                    $clean = preg_replace('/\s+readonly(?:=["\'][^"\']*["\'])?/i', '', $clean) . ' readonly';
                }
                $esc = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
                return '<input' . $clean . ' value="' . $esc . '">';
            },
            $html
        );

        // --- <textarea> ---
        $html = preg_replace_callback(
            '/<textarea(\s[^>]*)>(.*?)<\/textarea>/is',
            function ($m) use ($name_value_map, $lock_set) {
                $attrs = $m[1];
                if (!preg_match('/\bname=["\']([^"\']+)["\']/', $attrs, $nm)) return $m[0];
                $name = $nm[1];
                if (!array_key_exists($name, $name_value_map)) return $m[0];
                $locked = isset($lock_set[$name]);
                $clean  = $locked
                    ? preg_replace('/\s+readonly(?:=["\'][^"\']*["\'])?/i', '', $attrs) . ' readonly'
                    : $attrs;
                $esc = htmlspecialchars((string) $name_value_map[$name], ENT_QUOTES, 'UTF-8');
                return '<textarea' . $clean . '>' . $esc . '</textarea>';
            },
            $html
        );

        // --- <select> ---
        $html = preg_replace_callback(
            '/<select(\s[^>]*)>(.*?)<\/select>/is',
            function ($m) use ($name_value_map, $lock_set) {
                $attrs = $m[1];
                if (!preg_match('/\bname=["\']([^"\']+)["\']/', $attrs, $nm)) return $m[0];
                $name = $nm[1];
                if (!array_key_exists($name, $name_value_map)) return $m[0];
                $selected_val = (string) $name_value_map[$name];
                $locked = isset($lock_set[$name]);
                $clean  = $locked
                    ? preg_replace('/\s+readonly(?:=["\'][^"\']*["\'])?/i', '', $attrs) . ' readonly'
                    : $attrs;
                $inner = preg_replace_callback(
                    '/<option(\s[^>]*)>/is',
                    function ($om) use ($selected_val) {
                        $oc = preg_replace('/\s+selected(?:=["\'][^"\']*["\'])?/i', '', $om[1]);
                        $opt_val = '';
                        if (preg_match('/\bvalue=["\']([^"\']*)["\']/', $om[1], $vm)) $opt_val = $vm[1];
                        if ($opt_val === $selected_val) $oc .= ' selected';
                        return '<option' . $oc . '>';
                    },
                    $m[2]
                );
                return '<select' . $clean . '>' . $inner . '</select>';
            },
            $html
        );

        return $html;
    }

    /**
     * Replace <div data-gvv-type="signature"> elements in page HTML with the
     * interactive signature widget.  Returns the modified HTML string and sets
     * $has_signature_widget to true when at least one widget was injected.
     *
     * $sig_prefill: optional map of field_name => base64 string to restore a
     * previously submitted signature when re-displaying after a validation error.
     */
    /**
     * $existing_files: field_name => URL of an already-submitted signature image, used in
     * submission-edit mode (Forms_admin::submission_edit()) to show what was previously
     * signed and let the field stay empty ("keep") instead of forcing a redefinition.
     */
    public function inject_signature_widgets($html, &$has_signature_widget = false, array $sig_prefill = array(), array $existing_files = array()) {
        if (strpos($html, 'data-gvv-type') === false) {
            return $html;
        }

        $result = preg_replace_callback(
            '/<div([^>]*)\bdata-gvv-type=["\']signature["\']([^>]*)>(.*?)<\/div>/is',
            function ($matches) use (&$has_signature_widget, $sig_prefill, $existing_files) {
                $all_attrs = $matches[1] . $matches[2];

                preg_match('/data-gvv-name=["\']([^"\']+)["\']/', $all_attrs, $name_m);
                $field_name = isset($name_m[1]) ? trim($name_m[1]) : '';
                if ($field_name === '') {
                    return $matches[0]; // keep original if no name
                }

                preg_match('/data-gvv-required=["\']?true["\']?/i', $all_attrs, $req_m);
                $required = !empty($req_m);

                // Extract label from div text content
                $label = trim(strip_tags($matches[3]));
                if ($label === '') {
                    $label = $field_name;
                }

                $prefill = isset($sig_prefill[$field_name]) ? $sig_prefill[$field_name] : '';
                $existing_url = isset($existing_files[$field_name]) ? $existing_files[$field_name] : '';

                $has_signature_widget = true;
                return $this->render_signature_widget($field_name, $label, $required, $prefill, $existing_url);
            },
            $html
        );

        return ($result !== null) ? $result : $html;
    }

    /**
     * Replace the content of <div data-gvv-type="stamp"> elements with the
     * association stamp (Lot 17 / EF19). Only called from admin-only renders
     * (submission detail, PDF): the public form keeps the author's static
     * placeholder untouched. The div itself — and its inline position/width
     * style set by the form author — is kept; only its content changes.
     * With no stamp configured ($stamp_data_uri null), the div is emptied so
     * the placeholder never leaks into a printed answer.
     */
    public function inject_stamp($html, $stamp_data_uri = null) {
        if (stripos($html, 'data-gvv-type') === false) {
            return $html;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>');
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        $found = false;
        foreach (iterator_to_array($xpath->query('//*[@data-gvv-type]')) as $node) {
            if (strtolower(trim($node->getAttribute('data-gvv-type'))) !== 'stamp') {
                continue;
            }
            $found = true;
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }
            if ($stamp_data_uri) {
                $img = $dom->createElement('img');
                $img->setAttribute('src', $stamp_data_uri);
                $img->setAttribute('alt', '');
                $img->setAttribute('style', 'width:100%; height:auto; display:block;');
                $node->appendChild($img);
            }
        }
        if (!$found) {
            return $html;
        }

        $result = '';
        foreach ($dom->getElementsByTagName('body')->item(0)->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }
        return $result;
    }

    /**
     * Render the HTML for a composite signature widget.
     *
     * Three tabs: Draw (canvas + SignaturePad), Upload (image file), Type (handwriting font canvas).
     * Two hidden inputs transmit value and type (canvas|file|text) to the server.
     * The first call also emits the shared CSS/JS assets (once per page).
     *
     * $existing_preview_url: when set (submission-edit mode), shows the already-submitted
     * signature above the widget and makes it non-required — leaving the widget untouched
     * means "keep the existing signature" (Forms_admin::submission_edit_submit() only
     * replaces the stored file when a new value is actually posted).
     */
    public function render_signature_widget($field_name, $label = '', $required = false, $prefill_base64 = '', $existing_preview_url = '') {
        // An existing signature already satisfies "required" — leaving the widget
        // untouched keeps it, so the widget itself is never mandatory in this mode.
        if ($existing_preview_url !== '') {
            $required = false;
        }

        $fn = htmlspecialchars($field_name, ENT_QUOTES, 'UTF-8');
        $lbl = htmlspecialchars($label !== '' ? $label : $field_name, ENT_QUOTES, 'UTF-8');
        $req_attr = $required ? ' required' : '';
        $req_star = $required ? ' <span class="text-danger">*</span>' : '';

        $id_draw   = 'gvv-sig-draw-'   . $fn;
        $id_upload = 'gvv-sig-upload-' . $fn;
        $id_type   = 'gvv-sig-type-'   . $fn;
        $id_canvas = 'gvv-sig-canvas-' . $fn;
        $id_tcanv  = 'gvv-sig-tcanv-'  . $fn;

        $req_data = $required ? ' data-gvv-required="true"' : '';
        $html  = '<div class="gvv-signature-widget mb-3" data-sig-name="' . $fn . '"' . $req_data . '>' . "\n";
        $html .= '  <label class="form-label fw-semibold">' . $lbl . $req_star . '</label>' . "\n";

        if ($existing_preview_url !== '') {
            $html .= '  <div class="gvv-sig-existing-preview mb-2">' . "\n";
            $html .= '    <div class="small text-muted mb-1">Signature actuelle :</div>' . "\n";
            $html .= '    <img src="' . htmlspecialchars($existing_preview_url, ENT_QUOTES, 'UTF-8') . '" alt="' . $lbl . '"'
                   . ' style="max-height:80px;border:1px solid #dee2e6;border-radius:4px;background:#fff;padding:4px;" class="d-block">' . "\n";
            $html .= '    <div class="form-text">Laissez le champ ci-dessous inchangé pour la conserver, ou redéfinissez-la.</div>' . "\n";
            $html .= '  </div>' . "\n";
        }

        // Tabs
        $html .= '  <ul class="nav nav-tabs gvv-sig-tabs" role="tablist">' . "\n";
        $html .= '    <li class="nav-item"><button class="nav-link active" type="button" data-sig-tab="canvas">'
               . '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M15.502 1.94a.5.5 0 0 1 0 .706L14.459 3.69l-2-2L13.502.646a.5.5 0 0 1 .707 0l1.293 1.293zm-1.75 2.456-2-2L4.939 9.21a.5.5 0 0 0-.121.196l-.805 2.414a.25.25 0 0 0 .316.316l2.414-.805a.5.5 0 0 0 .196-.12l6.813-6.814z"/></svg>'
               . 'Dessiner</button></li>' . "\n";
        $html .= '    <li class="nav-item"><button class="nav-link" type="button" data-sig-tab="file">'
               . '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M4.5 3a2.5 2.5 0 0 1 5 0v9a1.5 1.5 0 0 1-3 0V5a.5.5 0 0 1 1 0v7a.5.5 0 0 0 1 0V3a1.5 1.5 0 1 0-3 0v9a2.5 2.5 0 0 0 5 0V5a.5.5 0 0 1 1 0v7a3.5 3.5 0 1 1-7 0V3z"/></svg>'
               . 'Importer</button></li>' . "\n";
        $html .= '    <li class="nav-item"><button class="nav-link" type="button" data-sig-tab="text">'
               . '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M0 4s0-2 2-2 2 2 2 2v8s0 2-2 2-2-2-2-2V4zm5 0v8a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2zm9 0s0-2 2-2 2 2 2 2v8s0 2-2 2-2-2-2-2V4z"/></svg>'
               . 'Taper</button></li>' . "\n";
        $html .= '  </ul>' . "\n";

        // Draw panel
        $html .= '  <div class="gvv-sig-panel border border-top-0 rounded-bottom p-3" data-sig-panel="canvas">' . "\n";
        $html .= '    <canvas id="' . $id_canvas . '" class="gvv-sig-draw-canvas d-block"'
               . ' style="border:1px solid #dee2e6;border-radius:4px;width:100%;max-width:600px;height:150px;touch-action:none;background:#fff;"></canvas>' . "\n";
        $html .= '    <button type="button" class="btn btn-sm btn-outline-secondary mt-2 gvv-sig-clear-btn">'
               . '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8 2.146 2.854z"/></svg>'
               . 'Effacer</button>' . "\n";
        $html .= '  </div>' . "\n";

        // Upload panel
        $html .= '  <div class="gvv-sig-panel border border-top-0 rounded-bottom p-3 d-none" data-sig-panel="file">' . "\n";
        $html .= '    <input type="file" name="' . $fn . '_file" class="form-control gvv-sig-file-input" accept="image/*">' . "\n";
        $html .= '    <div class="gvv-sig-upload-preview mt-2"></div>' . "\n";
        $html .= '  </div>' . "\n";

        // Type panel
        $html .= '  <div class="gvv-sig-panel border border-top-0 rounded-bottom p-3 d-none" data-sig-panel="text">' . "\n";
        $html .= '    <input type="text" class="form-control mb-2 gvv-sig-text-input" placeholder="Tapez votre signature..." autocomplete="off">' . "\n";
        $html .= '    <canvas id="' . $id_tcanv . '" class="gvv-sig-text-canvas d-block"'
               . ' style="border:1px solid #dee2e6;border-radius:4px;width:100%;max-width:600px;height:80px;background:#fff;"></canvas>' . "\n";
        $html .= '  </div>' . "\n";

        // Hidden inputs
        $prefill_attrs = '';
        if ($prefill_base64 !== '') {
            // The prefill may arrive as a bare base64 payload (re-display after a
            // validation error — always PNG) or as a full "data:<mime>;base64,<...>"
            // URI (GVV reference signature, which can be JPEG/GIF/WebP). Keep the bare
            // payload in value and carry the MIME in a separate attribute so the hidden
            // field never holds a "data:...;base64," string (CI2 global XSS filtering
            // strips that pattern on submit).
            $sig_mime    = 'image/png';
            $sig_payload = $prefill_base64;
            if (preg_match('#^data:([^;]+);base64,(.*)$#s', $prefill_base64, $mm)) {
                $sig_mime    = $mm[1];
                $sig_payload = $mm[2];
            }
            $prefill_attrs = ' value="' . htmlspecialchars($sig_payload, ENT_QUOTES, 'UTF-8') . '"'
                           . ' data-sig-prefill="1"'
                           . ' data-sig-prefill-mime="' . htmlspecialchars($sig_mime, ENT_QUOTES, 'UTF-8') . '"';
        }
        $html .= '  <input type="hidden" name="' . $fn . '" class="gvv-sig-value"' . $prefill_attrs . '>' . "\n";
        $html .= '  <input type="hidden" name="' . $fn . '_type" class="gvv-sig-type-hidden" value="canvas">' . "\n";
        $html .= '</div>' . "\n";

        if (!self::$signature_assets_emitted) {
            $html .= $this->build_signature_assets();
            self::$signature_assets_emitted = true;
        }

        return $html;
    }

    /**
     * Replace <div data-gvv-type="subform"> elements in page HTML with the
     * sub-form widget (Lot 11 — sous-formulaires).
     *
     * $widget_state: field_name => [
     *   'sub_url'    => URL opening the sub-form (new tab), carrying the reserved link_token param,
     *   'verify_url' => AJAX endpoint returning JSON {found, summary} for that token,
     *   'reset_url'  => URL that mints a fresh token and redirects straight to the sub-form ("remplir à nouveau"),
     *   'status'     => 'empty' | 'submitted',
     *   'summary'    => [['label' => ..., 'value' => ...], ...] (only when status === 'submitted'),
     * ]
     * A div whose name has no entry in $widget_state (e.g. missing data-gvv-form-slug) is left untouched.
     */
    public function inject_subform_widgets($html, &$has_subform_widget = false, array $widget_state = array()) {
        if (strpos($html, 'data-gvv-type') === false) {
            return $html;
        }

        $result = preg_replace_callback(
            '/<div([^>]*)\bdata-gvv-type=["\']subform["\']([^>]*)>(.*?)<\/div>/is',
            function ($matches) use (&$has_subform_widget, $widget_state) {
                $all_attrs = $matches[1] . $matches[2];

                preg_match('/data-gvv-name=["\']([^"\']+)["\']/', $all_attrs, $name_m);
                $field_name = isset($name_m[1]) ? trim($name_m[1]) : '';
                if ($field_name === '' || !isset($widget_state[$field_name])) {
                    return $matches[0];
                }

                preg_match('/data-gvv-required=["\']?true["\']?/i', $all_attrs, $req_m);
                $required = !empty($req_m);

                $label = trim(strip_tags($matches[3]));
                if ($label === '') {
                    $label = $field_name;
                }

                $has_subform_widget = true;
                $state = $widget_state[$field_name];
                return $this->render_subform_widget(
                    $field_name,
                    $label,
                    $required,
                    $state['sub_url'],
                    $state['verify_url'],
                    isset($state['status']) ? $state['status'] : 'empty',
                    isset($state['summary']) ? $state['summary'] : array(),
                    $state['reset_url']
                );
            },
            $html
        );

        return ($result !== null) ? $result : $html;
    }

    /**
     * Render the HTML for a sub-form link widget: an "open in new tab" link, a
     * "J'ai terminé, vérifier" button (AJAX check by link_token, revealed once the
     * link has been clicked), and, once a linked submission is found, a read-only
     * summary plus a "remplir à nouveau" link that mints a fresh token.
     */
    public function render_subform_widget($field_name, $label, $required, $sub_url, $verify_url, $status, array $summary, $reset_url) {
        $fn  = htmlspecialchars($field_name, ENT_QUOTES, 'UTF-8');
        $lbl = htmlspecialchars($label !== '' ? $label : $field_name, ENT_QUOTES, 'UTF-8');
        $req_star = $required ? ' <span class="text-danger">*</span>' : '';
        $req_data = $required ? ' data-gvv-required="true"' : '';
        $is_submitted = ($status === 'submitted');

        $html  = '<div class="gvv-subform-widget mb-3" data-subform-name="' . $fn . '"'
               . ' data-subform-status="' . ($is_submitted ? 'submitted' : 'empty') . '"' . $req_data . '>' . "\n";
        $html .= '  <label class="form-label fw-semibold">' . $lbl . $req_star . '</label>' . "\n";

        $html .= '  <div class="gvv-subform-empty' . ($is_submitted ? ' d-none' : '') . '">' . "\n";
        $html .= '    <a class="btn btn-outline-primary gvv-subform-open-link" target="_blank" rel="noopener"'
               . ' href="' . htmlspecialchars($sub_url, ENT_QUOTES, 'UTF-8') . '"'
               . ' data-verify-url="' . htmlspecialchars($verify_url, ENT_QUOTES, 'UTF-8') . '">'
               . 'Remplir le sous-formulaire <span aria-hidden="true">&#8599;</span></a>' . "\n";
        $html .= '    <button type="button" class="btn btn-outline-secondary ms-2 gvv-subform-verify-btn d-none">'
               . 'J\'ai terminé, vérifier</button>' . "\n";
        $html .= '    <div class="gvv-subform-status-msg small text-muted mt-1"></div>' . "\n";
        $html .= '  </div>' . "\n";

        $html .= '  <div class="gvv-subform-filled' . (!$is_submitted ? ' d-none' : '') . '">' . "\n";
        $html .= '    <div class="gvv-subform-summary border rounded p-2 small bg-light">' . "\n";
        $html .= $this->render_subform_summary_html($summary);
        $html .= '    </div>' . "\n";
        $html .= '    <a class="btn btn-sm btn-outline-secondary mt-2" target="_blank" rel="noopener"'
               . ' href="' . htmlspecialchars($reset_url, ENT_QUOTES, 'UTF-8') . '">'
               . 'Remplir à nouveau <span aria-hidden="true">&#8599;</span></a>' . "\n";
        $html .= '  </div>' . "\n";

        $html .= '</div>' . "\n";

        if (!self::$subform_assets_emitted) {
            $html .= $this->build_subform_assets();
            self::$subform_assets_emitted = true;
        }

        return $html;
    }

    private function render_subform_summary_html(array $summary) {
        if (empty($summary)) {
            return '      <span class="text-muted">Réponse enregistrée.</span>' . "\n";
        }

        $html = '      <dl class="row mb-0">' . "\n";
        foreach ($summary as $item) {
            $html .= '        <dt class="col-5 col-md-4">' . htmlspecialchars((string) $item['label'], ENT_QUOTES, 'UTF-8') . '</dt>' . "\n";
            $html .= '        <dd class="col-7 col-md-8">' . htmlspecialchars((string) $item['value'], ENT_QUOTES, 'UTF-8') . '</dd>' . "\n";
        }
        $html .= '      </dl>' . "\n";

        return $html;
    }

    /**
     * Shared JS for the sub-form widget: reveals the "vérifier" button once the
     * open link has been clicked, and performs the targeted AJAX status check —
     * never a full page reload of the master form (would discard unsaved input
     * on its other fields — see design notes § 17).
     */
    private function build_subform_assets() {
        return <<<'SUBJS'
<script>
(function () {
    'use strict';

    // Query-string names the receiving sub-form treats specially (see
    // Forms_public::index() $b_reserved) — never forwarded as prefill values,
    // even if the master page happens to have a same-named field.
    var RESERVED = ['page', 'token', 'subject_type', 'subject_id', 'link_token', 'lock', 'pilot_login', 'instructor_login'];
    var SKIP_TYPES = ['hidden', 'file', 'submit', 'reset', 'button'];

    // Best-effort prefill (Lot 11): forward whatever the visitor already typed
    // into the master form to the sub-form, by field name — the sub-form only
    // has matching inputs for the names it actually defines (Mechanism B /
    // inject_prefill_by_name), so unrelated names are silently ignored there.
    function buildPrefillQuery(form) {
        if (!form) return '';
        var params = [];
        form.querySelectorAll('input, select, textarea').forEach(function (el) {
            var name = el.getAttribute('name');
            if (!name || RESERVED.indexOf(name) !== -1) return;
            var type = (el.getAttribute('type') || '').toLowerCase();
            if (SKIP_TYPES.indexOf(type) !== -1) return;
            if ((type === 'checkbox' || type === 'radio') && !el.checked) return;
            var value = el.value;
            if (value === '' || value === null) return;
            params.push(encodeURIComponent(name) + '=' + encodeURIComponent(value));
        });
        return params.join('&');
    }

    // This script is inlined right after the *first* subform widget in the page
    // (only once per page — see self::$subform_assets_emitted), so at the time it
    // runs, widgets appearing later in the HTML haven't been parsed into the DOM
    // yet. Defer wiring until the whole document is parsed so every widget on the
    // page gets its click handlers, not just the first one.
    function wireWidgets() {
    document.querySelectorAll('.gvv-subform-widget').forEach(function (widget) {
        var link = widget.querySelector('.gvv-subform-open-link');
        var verifyBtn = widget.querySelector('.gvv-subform-verify-btn');
        var msg = widget.querySelector('.gvv-subform-status-msg');
        if (!link || !verifyBtn) return;

        link.addEventListener('click', function () {
            var extra = buildPrefillQuery(link.closest('form'));
            if (extra) {
                link.href += (link.href.indexOf('?') === -1 ? '?' : '&') + extra;
            }
            verifyBtn.classList.remove('d-none');
        });

        verifyBtn.addEventListener('click', function () {
            var url = link.dataset.verifyUrl;
            if (!url) return;
            verifyBtn.disabled = true;
            if (msg) msg.textContent = 'Vérification en cours...';

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    verifyBtn.disabled = false;
                    if (data && data.found) {
                        widget.dataset.subformStatus = 'submitted';
                        var emptyBlock = widget.querySelector('.gvv-subform-empty');
                        var filledBlock = widget.querySelector('.gvv-subform-filled');
                        var summaryBox = widget.querySelector('.gvv-subform-summary');
                        if (summaryBox && data.summary) {
                            summaryBox.innerHTML = renderSummary(data.summary);
                        }
                        if (emptyBlock) emptyBlock.classList.add('d-none');
                        if (filledBlock) filledBlock.classList.remove('d-none');
                    } else if (msg) {
                        msg.textContent = 'Réponse non trouvée pour le moment : terminez le sous-formulaire puis réessayez.';
                    }
                })
                .catch(function () {
                    verifyBtn.disabled = false;
                    if (msg) msg.textContent = 'Vérification impossible, réessayez.';
                });
        });
    });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wireWidgets);
    } else {
        wireWidgets();
    }

    function renderSummary(summary) {
        if (!summary.length) return '<span class="text-muted">Réponse enregistrée.</span>';
        var html = '<dl class="row mb-0">';
        summary.forEach(function (item) {
            html += '<dt class="col-5 col-md-4">' + esc(item.label) + '</dt>'
                 + '<dd class="col-7 col-md-8">' + esc(item.value) + '</dd>';
        });
        return html + '</dl>';
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = String(s);
        return d.innerHTML;
    }
})();
</script>
SUBJS;
    }

    /**
     * Upload one file per (field_name => $_FILES key) pair into $upload_base_dir/YYYY/MM.
     * Shared by Forms_public::submit() (public submission) and Forms_admin::submission_edit_submit()
     * (in-place edit of an existing submission) — same storage layout and validation rules for both.
     *
     * Returns ['files' => [...], 'errors' => [...]], same shape for both callers.
     */
    public function upload_submitted_files(array $file_field_keys, $upload_base_dir) {
        $CI = &get_instance();
        $CI->load->library('upload');

        $errors = array();
        $saved_files = array();

        // $upload_base_dir est relatif au type « uploads » ; storage_path aussi
        $relative_dir = $upload_base_dir . '/' . date('Y/m');
        $absolute_dir = rtrim(gvv_upload_path($relative_dir . '/'), '/');

        if (!is_dir($absolute_dir) && !@mkdir($absolute_dir, 0775, true)) {
            return array(
                'files'  => array(),
                'errors' => array('Impossible de preparer le repertoire de televersement.'),
            );
        }

        foreach ($file_field_keys as $field_name => $field_key) {
            if (!isset($_FILES[$field_key]) || empty($_FILES[$field_key]['name'])) {
                continue;
            }

            $config = array(
                'upload_path'   => $absolute_dir,
                'allowed_types' => 'pdf|jpg|jpeg|png|gif|webp|txt|csv|doc|docx|odt',
                'max_size'      => 10240,
                'encrypt_name'  => true,
            );

            $CI->upload->initialize($config);
            if (!$CI->upload->do_upload($field_key)) {
                $errors[] = html_escape('Upload impossible pour le champ fichier: ' . strip_tags($CI->upload->display_errors('', '')));
                continue;
            }

            $data = $CI->upload->data();
            $saved_files[] = array(
                'widget_name'   => (string) $field_name,
                'original_name' => isset($data['client_name']) ? $data['client_name'] : $data['orig_name'],
                'stored_name'   => $data['file_name'],
                'mime_type'     => isset($data['file_type']) ? $data['file_type'] : null,
                'size_bytes'    => isset($data['file_size']) ? (int) round($data['file_size'] * 1024) : null,
                'storage_path'  => $relative_dir . '/' . $data['file_name'],
            );
        }

        return array(
            'files'  => $saved_files,
            'errors' => $errors,
        );
    }

    /**
     * Decode a base64 PNG string and save it as a file in $upload_base_dir/YYYY/MM.
     * Shared by Forms_public::submit() and Forms_admin::submission_edit_submit() (see
     * upload_submitted_files() above for why this is a library method, not private per-controller).
     */
    public function make_signature_file($base64, $upload_base_dir, $widget_name) {
        // Une signature pèse quelques dizaines de Ko
        if (!is_string($base64) || strlen($base64) > self::SIGNATURE_MAX_BASE64) {
            return null;
        }

        $png_data = @base64_decode($base64, true);
        if ($png_data === false || strlen($png_data) < 67) { // 67 bytes = minimal valid PNG header
            return null;
        }

        // Verify PNG magic bytes
        if (substr($png_data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return null;
        }

        // Une image immense tient dans un petit fichier et épuise la mémoire
        // au moment de produire le PDF
        $taille = @getimagesizefromstring($png_data);
        if (!$taille || $taille[0] > self::SIGNATURE_MAX_PIXELS
                || $taille[1] > self::SIGNATURE_MAX_PIXELS) {
            return null;
        }

        // $upload_base_dir est relatif au type « uploads » ; storage_path aussi
        $relative_dir  = $upload_base_dir . '/' . date('Y/m');
        $absolute_dir  = rtrim(gvv_upload_path($relative_dir . '/'), '/');

        if (!is_dir($absolute_dir) && !@mkdir($absolute_dir, 0775, true)) {
            return null;
        }

        $stored_name   = 'sig_' . uniqid('', true) . '.png';
        $absolute_path = $absolute_dir . '/' . $stored_name;

        if (@file_put_contents($absolute_path, $png_data) === false) {
            return null;
        }

        return array(
            'widget_name'   => (string) $widget_name,
            'original_name' => 'signature.png',
            'stored_name'   => $stored_name,
            'mime_type'     => 'image/png',
            'size_bytes'    => strlen($png_data),
            'storage_path'  => $relative_dir . '/' . $stored_name,
        );
    }

    /**
     * Enregistre les signatures dessinées d'une page de formulaire.
     *
     * @param array $signatures nom du champ => image en base64
     * @return array 'files' (nom du champ => fichier) et 'refusees' (noms des
     *         champs dont l'image n'a pas pu être enregistrée)
     */
    public function make_signature_files(array $signatures, $upload_base_dir) {
        $files = array();
        $refusees = array();
        foreach ($signatures as $field_name => $base64) {
            $file = $this->make_signature_file($base64, $upload_base_dir, $field_name);
            if ($file) {
                $files[$field_name] = $file;
            } else {
                $refusees[] = $field_name;
            }
        }
        return array('files' => $files, 'refusees' => $refusees);
    }

    /** Supprime des fichiers enregistrés pour une réponse qui n'aboutit pas */
    public function delete_stored_files(array $files) {
        foreach ($files as $file) {
            $path = gvv_file_path('uploads', $file['storage_path']);
            if ($path) {
                @unlink($path);
            }
        }
    }

    /**
     * Append client-side validation script to page HTML (emitted once per request).
     *
     * The script disables HTML5 native validation bubbles and replaces them with
     * Bootstrap is-invalid highlighting + an inline invalid-feedback message per
     * field + a summary alert at the top of the form listing all missing fields.
     * It handles regular required inputs, checkboxes, and GVV signature widgets.
     */
    public function inject_validation_script($html) {
        if (self::$validation_script_emitted) {
            return $html;
        }
        self::$validation_script_emitted = true;
        return $html . $this->build_validation_script();
    }

    private function build_validation_script() {
        return <<<'VALJS'
<style>
input.is-invalid,textarea.is-invalid,select.is-invalid{border-color:#dc3545!important;border-width:1px;border-style:solid;outline:none;}
.gvv-invalid-feedback{display:block;color:#dc3545;font-size:.875em;margin-top:.25rem;}
.gvv-sig-invalid>.gvv-sig-panel,
.gvv-sig-invalid .gvv-sig-tabs{outline:2px solid #dc3545;border-radius:4px;}
.gvv-sig-error{display:block;color:#dc3545;font-size:.875em;margin-top:.25rem;}
.gvv-subform-invalid{outline:2px solid #dc3545;border-radius:4px;padding:.5rem;}
.gvv-subform-error{display:block;color:#dc3545;font-size:.875em;margin-top:.25rem;}
</style>
<script>
(function () {
    'use strict';

    function init() {
        var form = document.querySelector('form[action*="forms/submit"]');
        if (!form) return;

        /* Disable HTML5 native validation bubbles — we handle display ourselves */
        form.setAttribute('novalidate', 'novalidate');

        form.addEventListener('submit', function (e) {
            /* "Page précédente" is always allowed to leave the page incomplete —
             * the visitor comes back to finish it later (server accepts it too,
             * see Forms_public::submit()'s nav_action === 'prev' branch). */
            if (e.submitter && e.submitter.name === 'nav_action' && e.submitter.value === 'prev') {
                return;
            }
            clearErrors(form);
            var missing = [];

            /* 1. Standard required inputs / selects / textareas */
            form.querySelectorAll('input[required],textarea[required],select[required]').forEach(function (el) {
                if (el.closest('.gvv-signature-widget')) return; /* handled below */
                if (isEmpty(el)) {
                    markFieldInvalid(el);
                    missing.push(getLabel(el));
                }
            });

            /* 2. Required signature widgets
             * The widget's own submit listener (registered earlier) has already
             * populated the hidden .gvv-sig-value input before this runs. */
            form.querySelectorAll('.gvv-signature-widget[data-gvv-required="true"]').forEach(function (widget) {
                var typeInput  = widget.querySelector('.gvv-sig-type-hidden');
                var valueInput = widget.querySelector('.gvv-sig-value');
                var mode = typeInput ? typeInput.value : 'canvas';
                var empty = false;
                if (mode === 'file') {
                    var fi = widget.querySelector('.gvv-sig-file-input');
                    empty = !fi || !fi.files || fi.files.length === 0;
                } else {
                    empty = !valueInput || valueInput.value.trim() === '';
                }
                if (empty) {
                    markSigInvalid(widget);
                    var lbl = widget.querySelector('.form-label');
                    missing.push(lbl ? lbl.textContent.trim().replace(/\s*\*\s*$/, '').trim() : 'Signature');
                }
            });

            /* 3. Required sub-form widgets (Lot 11) — status is set to "submitted"
             * either at server render time or by the widget's own verify AJAX call. */
            form.querySelectorAll('.gvv-subform-widget[data-gvv-required="true"]').forEach(function (widget) {
                if (widget.dataset.subformStatus !== 'submitted') {
                    markSubformInvalid(widget);
                    var lbl = widget.querySelector('.form-label');
                    missing.push(lbl ? lbl.textContent.trim().replace(/\s*\*\s*$/, '').trim() : 'Sous-formulaire');
                }
            });

            if (missing.length > 0) {
                e.preventDefault();
                showSummary(form, missing);
                var first = form.querySelector('.is-invalid, .gvv-sig-invalid, .gvv-subform-invalid');
                if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }

    function isEmpty(el) {
        if (el.type === 'checkbox') return !el.checked;
        if (el.type === 'radio')    return !document.querySelector('input[name="' + esc(el.name) + '"]:checked');
        return el.value.trim() === '';
    }

    function getLabel(el) {
        var field = el.closest('.field');
        if (field) {
            var lbl = field.querySelector('label');
            if (lbl) return lbl.textContent.trim().replace(/\s*\*\s*$/, '').trim();
        }
        return el.name || 'Champ';
    }

    function markFieldInvalid(el) {
        el.classList.add('is-invalid');
        var parent = el.parentNode;
        if (!parent.querySelector('.gvv-invalid-feedback')) {
            var fb = document.createElement('div');
            fb.className = 'gvv-invalid-feedback';
            fb.textContent = 'Ce champ est obligatoire.';
            parent.insertBefore(fb, el.nextSibling);
        }
        if (!el.dataset.gvvValidationBound) {
            el.dataset.gvvValidationBound = '1';
            var clear = function () {
                if (!isEmpty(el)) {
                    el.classList.remove('is-invalid');
                    var fb = el.parentNode.querySelector('.gvv-invalid-feedback');
                    if (fb) fb.remove();
                    var f = el.closest('form[action*="forms/submit"]');
                    if (f) checkAllClear(f);
                }
            };
            el.addEventListener('input',  clear);
            el.addEventListener('change', clear);
        }
    }

    function checkAllClear(form) {
        if (form.querySelectorAll('.is-invalid, .gvv-sig-invalid').length === 0) {
            var s = form.querySelector('.gvv-validation-summary');
            if (s) s.remove();
        }
    }

    function markSigInvalid(widget) {
        widget.classList.add('gvv-sig-invalid');
        if (!widget.querySelector('.gvv-sig-error')) {
            var fb = document.createElement('div');
            fb.className = 'gvv-sig-error';
            fb.textContent = 'La signature est obligatoire.';
            widget.appendChild(fb);
        }
        if (!widget.dataset.gvvSigBound) {
            widget.dataset.gvvSigBound = '1';
            var canvas = widget.querySelector('.gvv-sig-draw-canvas');
            if (canvas) {
                ['pointerup', 'mouseup', 'touchend'].forEach(function (ev) {
                    canvas.addEventListener(ev, function () { clearSigError(widget); });
                });
            }
            var fileInput = widget.querySelector('.gvv-sig-file-input');
            if (fileInput) {
                fileInput.addEventListener('change', function () {
                    if (fileInput.files && fileInput.files.length > 0) clearSigError(widget);
                });
            }
            var textInput = widget.querySelector('.gvv-sig-text-input');
            if (textInput) {
                textInput.addEventListener('input', function () {
                    if (textInput.value.trim() !== '') clearSigError(widget);
                });
            }
        }
    }

    function clearSigError(widget) {
        widget.classList.remove('gvv-sig-invalid');
        var fb = widget.querySelector('.gvv-sig-error');
        if (fb) fb.remove();
        var f = widget.closest('form[action*="forms/submit"]');
        if (f) checkAllClear(f);
    }

    function markSubformInvalid(widget) {
        widget.classList.add('gvv-subform-invalid');
        if (!widget.querySelector('.gvv-subform-error')) {
            var fb = document.createElement('div');
            fb.className = 'gvv-subform-error small';
            fb.textContent = 'Ce sous-formulaire doit être rempli et vérifié avant de continuer.';
            widget.appendChild(fb);
        }
    }

    function showSummary(form, labels) {
        var alert = document.createElement('div');
        alert.className = 'alert alert-danger gvv-validation-summary';
        alert.setAttribute('role', 'alert');
        var items = labels.map(function (l) {
            return '<li>' + esc(l) + '</li>';
        }).join('');
        alert.innerHTML = '<strong>Veuillez renseigner les champs obligatoires :</strong>'
            + '<ul class="mb-0 mt-1">' + items + '</ul>';
        form.insertBefore(alert, form.firstChild);
        alert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('.gvv-invalid-feedback').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.gvv-sig-invalid').forEach(function (el) { el.classList.remove('gvv-sig-invalid'); });
        form.querySelectorAll('.gvv-sig-error').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.gvv-subform-invalid').forEach(function (el) { el.classList.remove('gvv-subform-invalid'); });
        form.querySelectorAll('.gvv-subform-error').forEach(function (el) { el.remove(); });
        var s = form.querySelector('.gvv-validation-summary');
        if (s) s.remove();
    }

    function esc(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
VALJS;
    }

    private function build_signature_assets() {
        // Google Font for handwriting (Caveat) + CSS isolation for the widget
        $out = '<style>' . "\n"
             . '@import url(\'https://fonts.googleapis.com/css2?family=Caveat:wght@600&display=swap\');' . "\n"
             // Isolate the widget from unscoped form CSS (e.g. bare `input[type="text"]` rules)
             . '.gvv-signature-widget { all: initial; display: block; font-family: inherit; }' . "\n"
             . '.gvv-signature-widget * { box-sizing: border-box; }' . "\n"
             . '.gvv-signature-widget .form-label { display: block; margin-bottom: 0.5rem; font-size: 1rem; font-weight: 600; color: #212529; }' . "\n"
             . '.gvv-signature-widget .text-danger { color: #dc3545; }' . "\n"
             . '.gvv-signature-widget .nav { display: flex; flex-wrap: wrap; padding-left: 0; margin-bottom: 0; list-style: none; }' . "\n"
             . '.gvv-signature-widget .nav-tabs { border-bottom: 1px solid #dee2e6; }' . "\n"
             . '.gvv-signature-widget .nav-item { display: list-item; }' . "\n"
             . '.gvv-signature-widget .nav-link { display: block; padding: 0.5rem 1rem; color: #0d6efd; text-decoration: none; background: none; border: 1px solid transparent; border-radius: 0.375rem 0.375rem 0 0; cursor: pointer; font-size: 0.875rem; }' . "\n"
             . '.gvv-signature-widget .nav-link.active { color: #495057; background-color: #fff; border-color: #dee2e6 #dee2e6 #fff; }' . "\n"
             . '.gvv-signature-widget .gvv-sig-panel { display: block; padding: 1rem; border: 1px solid #dee2e6; border-top: none; border-radius: 0 0 0.375rem 0.375rem; background: #fff; }' . "\n"
             . '.gvv-signature-widget .gvv-sig-panel.d-none { display: none !important; }' . "\n"
             . '.gvv-signature-widget input[type="text"] { display: block; width: 100%; padding: 0.375rem 0.75rem; font-size: 1rem; font-weight: 400; line-height: 1.5; color: #212529; background-color: #fff; background-clip: padding-box; border: 1px solid #dee2e6; border-radius: 0.375rem; outline: revert; flex: unset; margin: 0 0 0.5rem 0; }' . "\n"
             . '.gvv-signature-widget input[type="file"] { display: block; width: 100%; font-size: 0.875rem; }' . "\n"
             . '.gvv-signature-widget .btn { display: inline-block; padding: 0.25rem 0.5rem; font-size: 0.875rem; border-radius: 0.25rem; cursor: pointer; border: 1px solid transparent; background: none; }' . "\n"
             . '.gvv-signature-widget .btn-outline-secondary { color: #6c757d; border-color: #6c757d; }' . "\n"
             . '.gvv-signature-widget .btn-outline-secondary:hover { background-color: #6c757d; color: #fff; }' . "\n"
             . '.gvv-signature-widget .mt-2 { margin-top: 0.5rem !important; }' . "\n"
             . '.gvv-signature-widget .mb-3 { margin-bottom: 1rem !important; }' . "\n"
             . '.gvv-signature-widget .fw-semibold { font-weight: 600 !important; }' . "\n"
             . '</style>' . "\n";

        $out .= <<<'JS'
<script>
(function () {
    'use strict';

    function initWidget(widget) {
        var name = widget.getAttribute('data-sig-name');
        if (!name || widget.dataset.sigInited) return;
        widget.dataset.sigInited = '1';

        var drawPanel   = widget.querySelector('[data-sig-panel="canvas"]');
        var uploadPanel = widget.querySelector('[data-sig-panel="file"]');
        var typePanel   = widget.querySelector('[data-sig-panel="text"]');
        var drawCanvas  = drawPanel  ? drawPanel.querySelector('.gvv-sig-draw-canvas') : null;
        var textCanvas  = typePanel  ? typePanel.querySelector('.gvv-sig-text-canvas') : null;
        var fileInput   = uploadPanel ? uploadPanel.querySelector('.gvv-sig-file-input') : null;
        var valueInput  = widget.querySelector('.gvv-sig-value');
        var typeInput   = widget.querySelector('.gvv-sig-type-hidden');
        var clearBtn    = drawPanel  ? drawPanel.querySelector('.gvv-sig-clear-btn') : null;
        var textInput   = typePanel  ? typePanel.querySelector('.gvv-sig-text-input') : null;
        var preview     = uploadPanel ? uploadPanel.querySelector('.gvv-sig-upload-preview') : null;

        var pad       = null;
        var activeTab = 'canvas';

        // --- Init SignaturePad ---
        if (drawCanvas && typeof SignaturePad !== 'undefined') {
            var ratio = Math.max(window.devicePixelRatio || 1, 1);
            drawCanvas.width  = drawCanvas.offsetWidth  * ratio;
            drawCanvas.height = drawCanvas.offsetHeight * ratio;
            drawCanvas.getContext('2d').scale(ratio, ratio);
            pad = new SignaturePad(drawCanvas, { backgroundColor: 'rgb(255,255,255)' });
        }

        // --- Restore prefill (GVV reference signature, or signature kept after a
        //     validation failure). The payload may be PNG or an uploaded JPEG/GIF/WebP,
        //     so the MIME comes from data-sig-prefill-mime (default image/png). ---
        if (valueInput && valueInput.getAttribute('data-sig-prefill') === '1' && valueInput.value) {
            var prefillMime = valueInput.getAttribute('data-sig-prefill-mime') || 'image/png';
            var prefillUrl  = 'data:' + prefillMime + ';base64,' + valueInput.value;
            var drawPrefillOnCanvas = function () {
                if (!drawCanvas) return;
                var img = new Image();
                img.onload = function () {
                    drawCanvas.getContext('2d').drawImage(img, 0, 0, drawCanvas.offsetWidth, drawCanvas.offsetHeight);
                };
                img.src = prefillUrl;
            };
            if (pad) {
                // Use SignaturePad v4 API so internal state matches the canvas;
                // fall back to a raw canvas draw if the image fails to decode.
                pad.fromDataURL(prefillUrl).catch(function () {
                    requestAnimationFrame(drawPrefillOnCanvas);
                });
            } else if (drawCanvas) {
                requestAnimationFrame(drawPrefillOnCanvas);
            }
        }

        // --- Tab switching ---
        widget.querySelectorAll('[data-sig-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var tab = this.getAttribute('data-sig-tab');
                activeTab = tab;
                widget.querySelectorAll('[data-sig-tab]').forEach(function (b) { b.classList.remove('active'); });
                this.classList.add('active');
                [drawPanel, uploadPanel, typePanel].forEach(function (p) { if (p) p.classList.add('d-none'); });
                var map = { canvas: drawPanel, file: uploadPanel, text: typePanel };
                if (map[tab]) map[tab].classList.remove('d-none');
                typeInput.value = tab;
            });
        });

        // --- Clear draw canvas ---
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                if (pad) pad.clear();
                valueInput.value = '';
            });
        }

        // --- File upload preview ---
        if (fileInput) {
            fileInput.addEventListener('change', function () {
                if (!this.files || !this.files[0]) return;
                var reader = new FileReader();
                reader.onload = function (e) {
                    if (preview) {
                        preview.innerHTML = '<img src="' + e.target.result
                            + '" style="max-width:300px;max-height:150px;border:1px solid #dee2e6;border-radius:4px;" alt="">';
                    }
                };
                reader.readAsDataURL(this.files[0]);
            });
        }

        // --- Typed signature: render on canvas ---
        var sigFont = 'Caveat';
        var sigFontLoaded = false;

        function renderTypedSig(text) {
            if (!textCanvas) return;
            var w = textCanvas.offsetWidth  || 600;
            var h = textCanvas.offsetHeight || 80;
            // Only reset intrinsic dimensions when they differ (avoids clearing a valid drawing)
            if (textCanvas.width !== w)  textCanvas.width  = w;
            if (textCanvas.height !== h) textCanvas.height = h;
            var ctx = textCanvas.getContext('2d');
            ctx.fillStyle = 'rgb(255,255,255)';
            ctx.fillRect(0, 0, w, h);
            if (text) {
                ctx.fillStyle = '#1a1a1a';
                ctx.font = Math.round(h * 0.65) + 'px "' + sigFont + '", cursive';
                ctx.textBaseline = 'middle';
                ctx.fillText(text, 16, h / 2);
            }
        }

        function drawTypedSig(text) {
            renderTypedSig(text);
            // If the web font is not yet ready, schedule a redraw after it loads
            if (!sigFontLoaded && document.fonts && document.fonts.load) {
                var size = Math.round((textCanvas.offsetHeight || 80) * 0.65);
                document.fonts.load(size + 'px "' + sigFont + '"').then(function () {
                    sigFontLoaded = true;
                    if (textInput && textInput.value) renderTypedSig(textInput.value);
                });
            }
        }
        if (textInput) {
            textInput.addEventListener('input', function () { drawTypedSig(this.value); });
        }

        // --- Prepare hidden value before form submit ---
        var form = widget.closest('form');
        if (form) {
            form.addEventListener('submit', function () {
                if (activeTab === 'canvas' || activeTab === 'text') {
                    var src = activeTab === 'canvas' ? drawCanvas : textCanvas;
                    if (!src) return;
                    // Skip if canvas is blank; but keep a prefill value if the user did not redraw
                    if (activeTab === 'canvas' && pad && pad.isEmpty()) {
                        if (!valueInput.value) valueInput.value = '';
                        return;
                    }
                    if (activeTab === 'text' && (!textInput || textInput.value.trim() === '')) {
                        valueInput.value = '';
                        return;
                    }
                    // Ensure the typed canvas reflects the current text before capturing
                    if (activeTab === 'text' && textInput) {
                        drawTypedSig(textInput.value);
                    }
                    // Normalise to 600×200
                    var norm = document.createElement('canvas');
                    norm.width = 600; norm.height = 200;
                    var ctx = norm.getContext('2d');
                    ctx.fillStyle = 'rgb(255,255,255)';
                    ctx.fillRect(0, 0, 600, 200);
                    ctx.drawImage(src, 0, 0, 600, 200);
                    var dataUrl = norm.toDataURL('image/png');
                    // Strip prefix — CI2 XSS filter strips "data:...base64,..." patterns
                    valueInput.value = dataUrl.substring('data:image/png;base64,'.length);
                }
                // file mode: the file input submits itself, no extra action needed
            });
        }
    }

    function initAll() {
        document.querySelectorAll('.gvv-signature-widget').forEach(initWidget);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
</script>
JS;

        return $out;
    }
}
