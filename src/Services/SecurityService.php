<?php
    /**
     * Security Service
     *
     * @package ProfDesigns\Guardian\Services
     */

    declare( strict_types=1 );

    namespace ProfDesigns\Guardian\Services;

    use ProfDesigns\Guardian\Application;

    /**
     * Class SecurityService
     *
     * Provides security hardening by disabling file editors while still allowing
     * automatic updates. This is a safer alternative to DISALLOW_FILE_MODS which
     * blocks both editing AND updates.
     *
     * @package ProfDesigns\Guardian\Services
     * @since   1.0.0
     */
    class SecurityService {
        /**
         * Capabilities denied while lock mode is active.
         */
        public const LOCK_BLOCKED_CAPS = [
            // Intentionally keep activate_plugins allowed so admins can open Plugins list
            // and deactivate problematic plugins while install/update/delete remain locked.
            'install_plugins',
            'upload_plugins',
            'update_plugins',
            'delete_plugins',
            'install_themes',
            'upload_themes',
            'update_themes',
            'delete_themes',
            'update_core',
        ];

        /**
         * Upload types that can run scripts in the browser. Allowed only for users with
         * `unfiltered_upload`; script-free SVG is allowed unless PROFDESIGNS_GUARDIAN_ALLOW_SVG is false.
         */
        public const ACTIVE_CONTENT_EXTENSIONS = [ 'svg', 'svgz', 'html', 'htm', 'xhtml', 'js', 'mjs' ];

        /**
         * Files up to this size are scanned in full for embedded code.
         */
        public const CONTENT_SCAN_FULL_LIMIT = 5242880; // 5 MB

        /**
         * Larger files: bytes scanned at the start and at the end.
         */
        public const CONTENT_SCAN_EDGE_BYTES = 262144; // 256 KB

        /**
         * The application instance
         *
         * @var Application
         */
        protected Application $app;

        /**
         * SecurityService constructor
         *
         * @param Application $app Application instance
         */
        public function __construct( Application $app ) {
            $this->app = $app;
        }

        /**
         * Disable WordPress file editors
         *
         * @return void
         */
        public function disableFileEditors(): void {
            if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
                define( 'DISALLOW_FILE_EDIT', true );
            }
        }

        /**
         * Remove admin menu items for file editors
         *
         * @return void
         */
        public function removeEditorMenus(): void {
            remove_submenu_page( 'themes.php', 'theme-editor.php' );
            remove_submenu_page( 'plugins.php', 'plugin-editor.php' );

            if ( $this->isLockModsEnabled() ) {
                remove_submenu_page( 'index.php', 'update-core.php' );
                remove_submenu_page( 'plugins.php', 'plugin-install.php' );
                remove_submenu_page( 'themes.php', 'theme-install.php' );
            }
        }

        /**
         * Remove plugin installation/management capabilities from editor role
         *
         * @return void
         */
        public function removeEditorCapabilities(): void {
            $editor = get_role( 'editor' );
            if ( $editor ) {
                $editor->remove_cap( 'install_plugins' );
                $editor->remove_cap( 'activate_plugins' );
                $editor->remove_cap( 'update_plugins' );
                $editor->remove_cap( 'delete_plugins' );
                $editor->remove_cap( 'install_themes' );
                $editor->remove_cap( 'update_themes' );
                $editor->remove_cap( 'delete_themes' );
                prof_guardian_log( '[Guardian] Editor capabilities removed' );
            }
        }

        /**
         * Block access to update pages when modifications are locked
         *
         * @return void
         */
        public function blockUpdatePages(): void {
            if ( ! $this->isLockModsEnabled() ) {
                return;
            }

            global $pagenow;

            $blocked_pages = [
                'update-core.php',
                'plugin-install.php',
                'plugin-editor.php',
                'theme-install.php',
                'theme-editor.php',
                'update.php',
            ];

            if ( in_array( $pagenow, $blocked_pages, true ) ) {
                wp_die( esc_html__( 'Plugin and theme modifications are currently locked.', 'prof-designs-guardian' ), esc_html__( 'Access Denied', 'prof-designs-guardian' ), [ 'response' => 403 ] );
            }
        }

        /**
         * Hide locked UI elements when modifications are locked
         *
         * @return void
         */
        public function hideLockedUiElements(): void {
            if ( ! $this->isLockModsEnabled() ) {
                return;
            }

            echo '<style>
            .plugin-card-top .install-now,
            .plugin-action-buttons .button,
            #plugin_update_from_iframe,
            .update-link { display: none !important; }
        </style>';
        }

        /**
         * Remove plugin action links when modifications are locked
         *
         * @param array  $actions     Plugin action links
         * @param string $plugin_file Plugin file path
         *
         * @return array
         */
        public function removePluginActionLinks( array $actions, string $plugin_file ): array {
            if ( $this->isLockModsEnabled() ) {
                unset( $actions['delete'], $actions['edit'] );
            }

            return $actions;
        }

        /**
         * Remove theme action links when modifications are locked
         *
         * @param array $actions Theme action links
         * @param mixed $theme   Theme context passed by WordPress filter
         *
         * @return array
         */
        public function removeThemeActionLinks( array $actions, $theme = null ): array {
            if ( $this->isLockModsEnabled() ) {
                unset( $actions['delete'] );
            }

            return $actions;
        }

        /**
         * Remove updates menu from admin bar
         *
         * @param \WP_Admin_Bar $wp_admin_bar WordPress admin bar instance
         *
         * @return void
         */
        public function removeAdminBarUpdates( \WP_Admin_Bar $wp_admin_bar ): void {
            if ( $this->isLockModsEnabled() ) {
                $wp_admin_bar->remove_node( 'updates' );
            }
        }

        /**
         * Enforce lock mode through WordPress core's own file-modification switch.
         *
         * Hooked to `file_mod_allowed`. Core's map_meta_cap() asks
         * wp_is_file_mod_allowed( 'capability_update_core' ) for every capability in
         * LOCK_BLOCKED_CAPS and adds `do_not_allow` when it is false — exactly how
         * DISALLOW_FILE_MODS works. Unlike a `user_has_cap` filter this:
         *  - also binds multisite super admins (they honour `do_not_allow`);
         *  - leaves Site Health intact (`view_site_health_checks`, `update_https`);
         *  - leaves automatic updates intact (they use the `automatic_updater` context).
         *
         * The `install_plugins` context is used by the Connectors screen (WP 7.0+)
         * to hide plugin installation UI.
         *
         * @param mixed  $allowed Whether file modifications are allowed.
         * @param string $context The usage context.
         *
         * @return mixed
         */
        public function filterFileModAllowed( $allowed, $context = '' ) {
            if ( $this->isLockModsEnabled()
                 && in_array( $context, [ 'capability_update_core', 'install_plugins' ], true ) ) {
                return false;
            }

            return $allowed;
        }

        /**
         * Block suspicious file uploads
         *
         * Hooked to both `wp_handle_upload_prefilter` (form/multipart uploads) and
         * `wp_handle_sideload_prefilter` (REST raw-body uploads, URL sideloads,
         * media_handle_sideload()), which pass the same $file array shape.
         *
         * @param array $file Upload file data
         *
         * @return array
         */
        public function blockSuspiciousUploads( array $file ): array {
            $filename = isset( $file['name'] ) && is_string( $file['name'] ) ? $file['name'] : '';

            if ( $filename === '' ) {
                return $file;
            }

            $normalized_name = strtolower( $filename );
            $tmp_name        = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';

            // Block user.ini variants explicitly; multi-part suffixes are not caught by last-segment checks.
            if ( preg_match( '/(^|\.)user\.ini$/', $normalized_name ) ) {
                $file['error'] = sprintf( __( 'File upload blocked: "%s" is not allowed.', 'prof-designs-guardian' ), $filename );
                prof_guardian_log( "[Guardian] Blocked suspicious upload (user.ini): {$filename}" );

                return $file;
            }

            // Deny dangerous executable/script extensions outright.
            $blocked_extensions = [
                'php',
                'php3',
                'php4',
                'php5',
                'php7',
                'php8',
                'phtml',
                'pht',
                'phar',
                'phps',
                'cgi',
                'pl',
                'py',
                'jsp',
                'asp',
                'aspx',
                'shtml',
                'htaccess',
                'suspected',
                'susp',
                'exe',
                'com',
                'bat',
                'cmd',
                'sh',
                'bash',
                'jar',
                'vbs',
                'dll',
                'so',
                'ps1',
            ];

            $path_parts = explode( '.', $normalized_name );
            $last_ext   = count( $path_parts ) > 1 ? (string) end( $path_parts ) : '';

            if ( $last_ext !== '' && in_array( $last_ext, $blocked_extensions, true ) ) {
                $file['error'] = sprintf( __( 'File upload blocked: "%s" uses a disallowed extension.', 'prof-designs-guardian' ), $filename );
                prof_guardian_log( "[Guardian] Blocked suspicious upload (extension): {$filename}" );

                return $file;
            }

            // Block dangerous double extensions like payload.php.jpg. Extensions that are also domain
            // endings are allowed here, because people name files after websites (www.example.com.png);
            // core makes them harmless when it saves the file (www.example.com_.png).
            if ( count( $path_parts ) > 2 ) {
                $middle_parts = array_diff( array_slice( $path_parts, 1, - 1 ), [ 'com', 'pl', 'py', 'sh', 'so' ] );
                foreach ( $middle_parts as $part ) {
                    if ( in_array( (string) $part, $blocked_extensions, true ) ) {
                        $file['error'] = sprintf( __( 'File upload blocked: "%s" contains a suspicious double extension.', 'prof-designs-guardian' ), $filename );
                        prof_guardian_log( "[Guardian] Blocked suspicious upload (double extension): {$filename}" );

                        return $file;
                    }
                }
            }

            // Block known web shell/malware naming patterns.
            $suspicious_patterns = [
                '/malware/i',
                '/c99shell/i',
                '/r57shell/i',
                '/shell[_-]?upload/i',
                '/webshell/i',
                '/^cmd\./i',
                '/\.php\./i',
                '/\.phtml\./i',
                '/\.phar\./i',
            ];

            foreach ( $suspicious_patterns as $pattern ) {
                if ( preg_match( $pattern, $filename ) ) {
                    $file['error'] = sprintf( __( 'File upload blocked: "%s" matches a suspicious pattern.', 'prof-designs-guardian' ), $filename );
                    prof_guardian_log( "[Guardian] Blocked suspicious upload (pattern): {$filename}" );

                    return $file;
                }
            }

            // Validate extension and MIME using WordPress helper when possible.
            if ( function_exists( 'wp_check_filetype_and_ext' ) && $tmp_name !== '' ) {
                $checked_type = wp_check_filetype_and_ext( $tmp_name, $filename );

                $checked_ext  = isset( $checked_type['ext'] )
                                && is_string( $checked_type['ext'] ) ? strtolower( $checked_type['ext'] ) : '';
                $checked_mime = isset( $checked_type['type'] )
                                && is_string( $checked_type['type'] ) ? strtolower( $checked_type['type'] ) : '';

                if ( $checked_ext !== '' && in_array( $checked_ext, $blocked_extensions, true ) ) {
                    $file['error'] = sprintf( __( 'File upload blocked: "%s" failed extension validation.', 'prof-designs-guardian' ), $filename );
                    prof_guardian_log( "[Guardian] Blocked suspicious upload (wp_check ext): {$filename}" );

                    return $file;
                }

                $blocked_mimes = [
                    'application/x-php',
                    'application/php',
                    'text/x-php',
                    'text/php',
                    'application/x-httpd-php',
                    'application/x-phar',
                    'text/x-shellscript',
                ];

                if ( $checked_mime !== '' && in_array( $checked_mime, $blocked_mimes, true ) ) {
                    $file['error'] = sprintf( __( 'File upload blocked: "%s" failed MIME validation.', 'prof-designs-guardian' ), $filename );
                    prof_guardian_log( "[Guardian] Blocked suspicious upload (wp_check mime): {$filename} ({$checked_mime})" );

                    return $file;
                }
            }

            // Files that run scripts in the browser (SVG, HTML, JS).
            $active_error = $this->checkActiveContent( $last_ext, $tmp_name );
            if ( $active_error !== null ) {
                $file['error'] = sprintf( $active_error, $filename );
                prof_guardian_log( "[Guardian] Blocked suspicious upload (active content): {$filename}" );

                return $file;
            }

            /**
             * Filters whether Guardian scans an upload's content for embedded code.
             *
             * @param bool  $scan Whether to scan. Default true; false for a plugin or theme ZIP
             *                    uploaded on the installer screen, see isInstallerPackage().
             * @param array $file Upload file data (name, tmp_name, ...).
             */
            if ( $tmp_name !== ''
                 && apply_filters( 'prof_guardian_scan_upload_content', ! $this->isInstallerPackage( $last_ext, $tmp_name ), $file ) ) {
                $marker = $this->findEmbeddedCode( $tmp_name );
                if ( $marker !== null ) {
                    $file['error'] = sprintf( __( 'File upload blocked: "%s" contains embedded code.', 'prof-designs-guardian' ), $filename );
                    prof_guardian_log( "[Guardian] Blocked suspicious upload (embedded code \"{$marker}\"): {$filename}" );

                    return $file;
                }
            }

            return $file;
        }

        /**
         * Whether the file is a plugin or theme ZIP uploaded on the installer screen
         * (Plugins/Themes → Add New → Upload).
         *
         * These packages contain PHP by design, and ZIP tools store small files uncompressed,
         * so the embedded-code scan would reject many of them. The capabilities are the ones
         * core requires on that screen; while lock mode is active nobody has them.
         *
         * @param string $ext      Lowercase last extension.
         * @param string $tmp_name Path to the uploaded file.
         *
         * @return bool
         */
        private function isInstallerPackage( string $ext, string $tmp_name ): bool {
            if ( $ext !== 'zip' || $tmp_name === '' ) {
                return false;
            }

            foreach ( [ 'pluginzip' => 'upload_plugins', 'themezip' => 'upload_themes' ] as $field => $capability ) {
                if ( ( $_FILES[ $field ]['tmp_name'] ?? '' ) === $tmp_name && current_user_can( $capability ) ) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Check uploads that can run scripts in the browser.
         *
         * SVG, HTML and JavaScript served from the site's own domain can run scripts in a
         * logged-in visitor's session (stored XSS), e.g. an editor attacking an administrator.
         * Allowed only for users with `unfiltered_upload`, except SVG/SVGZ: those are allowed by
         * default when no script content is found — a heuristic, so pair it with an SVG sanitizer
         * plugin. Set PROFDESIGNS_GUARDIAN_ALLOW_SVG to false to block all SVG.
         *
         * @param string $ext      Lowercase last extension.
         * @param string $tmp_name Path to the uploaded file, or '' when unavailable.
         *
         * @return string|null Error message with a %s placeholder for the filename, or null when allowed.
         */
        private function checkActiveContent( string $ext, string $tmp_name ): ?string {
            if ( ! in_array( $ext, self::ACTIVE_CONTENT_EXTENSIONS, true )
                 || current_user_can( 'unfiltered_upload' ) ) {
                return null;
            }

            // Default true: script-free SVG is allowed; set the constant to false to block all SVG.
            $svg_allowed = ! defined( 'PROFDESIGNS_GUARDIAN_ALLOW_SVG' )
                           || (bool) constant( 'PROFDESIGNS_GUARDIAN_ALLOW_SVG' );

            if ( ! $svg_allowed || ! in_array( $ext, [ 'svg', 'svgz' ], true ) ) {
                return __( 'File upload blocked: "%s" is a file type that can run scripts.', 'prof-designs-guardian' );
            }

            // Too large to check in full: rejected, because a script could follow the checked part.
            $svg = $tmp_name !== ''
                   && @filesize( $tmp_name ) <= self::CONTENT_SCAN_FULL_LIMIT ? @file_get_contents( $tmp_name ) : false;
            if ( $svg !== false && $ext === 'svgz' && function_exists( 'gzdecode' ) ) {
                $svg = @gzdecode( $svg, self::CONTENT_SCAN_FULL_LIMIT );
            }

            // Control characters are invalid in XML 1.0; here they mean another encoding (UTF-16,
            // ISO-2022-JP) that would hide markup from the patterns below.
            if ( ! is_string( $svg ) || $svg === '' || preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $svg ) !== 0 ) {
                return __( 'File upload blocked: "%s" could not be checked.', 'prof-designs-guardian' );
            }

            // Read it like a browser: decode references (&#106;avascript:), allow a namespace prefix
            // (<s:script>), ignore line breaks and tabs inside URLs. A regex error counts as a match.
            $svg    = html_entity_decode( $svg, ENT_QUOTES | ENT_XML1, 'UTF-8' );
            $active = '/<(?:[^\s<>:]++:)?(?:script|foreignobject|iframe|embed|object)|<!entity|<\?xml-stylesheet|\son[a-z]+\s*=/i';
            $urls   = '/javascript:|data:text\/html/i';
            if ( preg_match( $active, $svg ) !== 0
                 || preg_match( $urls, str_replace( [ "\t", "\n", "\r", ' ' ], '', $svg ) ) !== 0 ) {
                return __( 'File upload blocked: "%s" contains scripts.', 'prof-designs-guardian' );
            }

            return null;
        }

        /**
         * Look for PHP or web-shell code inside an uploaded file.
         *
         * Catches polyglots such as a valid GIF/JPEG with PHP appended, which pass core's
         * image validation. Files up to CONTENT_SCAN_FULL_LIMIT are scanned in full; larger
         * ones only at the start and end (CONTENT_SCAN_EDGE_BYTES each).
         *
         * Every file: `<?php`, `__halt_compiler`.
         * Text files only (no NUL byte in the first 8 KB): `<?=` and eval/assert of decoded payloads —
         * too short or too common to check in binary data without false positives.
         *
         * @param string $path Path to the file.
         *
         * @return string|null The marker found, or null when clean or unreadable.
         */
        private function findEmbeddedCode( string $path ): ?string {
            $size = @filesize( $path );
            if ( ! $size ) {
                return null;
            }

            if ( $size <= self::CONTENT_SCAN_FULL_LIMIT ) {
                $data = @file_get_contents( $path );
            } else {
                $data   = false;
                $handle = @fopen( $path, 'rb' );
                if ( $handle ) {
                    $head = (string) fread( $handle, self::CONTENT_SCAN_EDGE_BYTES );
                    fseek( $handle, - self::CONTENT_SCAN_EDGE_BYTES, SEEK_END );
                    $tail = (string) fread( $handle, self::CONTENT_SCAN_EDGE_BYTES );
                    fclose( $handle );
                    // Separator so a marker cannot be formed across the gap.
                    $data = $head . "\n" . $tail;
                }
            }

            if ( ! is_string( $data ) || $data === '' ) {
                return null;
            }

            $lower = strtolower( $data );

            foreach ( [ '<?php', '__halt_compiler' ] as $marker ) {
                if ( strpos( $lower, $marker ) !== false ) {
                    return $marker;
                }
            }

            $is_text = strpos( substr( $data, 0, 8192 ), "\0" ) === false;
            if ( $is_text ) {
                if ( strpos( $lower, '<?=' ) !== false ) {
                    return '<?=';
                }

                if ( preg_match( '/\b(?:eval|assert)\s*\(\s*(?:base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13)\s*\(/', $lower, $match ) ) {
                    return $match[0];
                }
            }

            return null;
        }

        /**
         * Block suspicious uploads written through wp_upload_bits()
         *
         * wp_upload_bits() has no prefilter; it is used by XML-RPC media uploads
         * (wp.uploadFile / metaWeblog.newMediaObject) and audio/video cover art.
         * Hooked to `wp_upload_bits`: returning a string aborts the write with that error.
         *
         * The bits are copied to a temporary file so the same name and content checks
         * as blockSuspiciousUploads() apply. If that copy cannot be made, the upload is
         * rejected: the content would otherwise be written unchecked.
         *
         * @param array|string $upload Upload data (name, bits, time), or an error string from an earlier filter.
         *
         * @return array|string
         */
        public function blockSuspiciousUploadBits( $upload ) {
            if ( ! is_array( $upload ) || ! isset( $upload['name'] ) || ! is_string( $upload['name'] ) ) {
                return $upload;
            }

            $file        = [
                'name'     => $upload['name'],
                'tmp_name' => '',
            ];
            $tmp         = '';
            $bits        = $upload['bits'] ?? '';
            $has_content = $bits !== '' && $bits !== false;

            if ( $has_content ) {
                // Core loads wp_tempnam() only in wp-admin and xmlrpc.php; plugins also call
                // wp_upload_bits() on the front end, in REST requests and in cron.
                if ( ! function_exists( 'wp_tempnam' ) ) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                }

                $tmp = (string) wp_tempnam( $upload['name'] );
                if ( $tmp !== '' && @file_put_contents( $tmp, $bits ) !== false ) {
                    $file['tmp_name'] = $tmp;
                }
            }

            try {
                $checked = $this->blockSuspiciousUploads( $file );

                // Fail closed: no temporary copy means the content checks were skipped.
                if ( empty( $checked['error'] ) && $has_content && $file['tmp_name'] === '' ) {
                    $checked['error'] = sprintf( __( 'File upload blocked: "%s" could not be checked.', 'prof-designs-guardian' ), $upload['name'] );
                    prof_guardian_log( "[Guardian] Blocked upload (upload_bits: temporary file could not be written): {$upload['name']}" );
                }

                // Same content check core applies to form uploads and sideloads in _wp_handle_upload():
                // the content must match the extension (e.g. a ".jpg" must be a real image).
                if ( empty( $checked['error'] )
                     && $file['tmp_name'] !== ''
                     && function_exists( 'wp_check_filetype_and_ext' )
                     && ! current_user_can( 'unfiltered_upload' ) ) {
                    $type = wp_check_filetype_and_ext( $file['tmp_name'], $upload['name'] );
                    if ( empty( $type['ext'] ) || empty( $type['type'] ) ) {
                        $checked['error'] = sprintf( __( 'File upload blocked: "%s" content does not match its file type.', 'prof-designs-guardian' ), $upload['name'] );
                        prof_guardian_log( "[Guardian] Blocked suspicious upload (upload_bits content mismatch): {$upload['name']}" );
                    }
                }
            } finally {
                if ( $tmp !== '' && file_exists( $tmp ) ) {
                    @unlink( $tmp );
                }
            }

            if ( isset( $checked['error'] ) && is_string( $checked['error'] ) && $checked['error'] !== '' ) {
                return $checked['error'];
            }

            return $upload;
        }

        /**
         * Protect uploads directory with .htaccess
         *
         * Guardian's rules are written as a marked block (BEGIN/END Prof Designs Guardian)
         * so rules added by other plugins in the same file are preserved.
         *
         * @return void
         */
        public function protectUploadsDirectory(): void {
            $upload_dir = wp_upload_dir();
            $basedir    = $upload_dir['basedir'] ?? '';
            if ( ! $basedir || ! is_dir( $basedir ) ) {
                return;
            }
            $htaccess_file = trailingslashit( $basedir ) . '.htaccess';
            $index_file    = trailingslashit( $basedir ) . 'index.php';

            // Defense-in-depth: ensure index.php exists even if .htaccess is ignored (e.g. Nginx).
            if ( ! file_exists( $index_file ) ) {
                $index_result = @file_put_contents( $index_file, "<?php\n// Silence is golden.\n", LOCK_EX );
                if ( $index_result === false ) {
                    prof_guardian_log( '[Guardian] Failed to create index.php in uploads directory' );
                }
            }

            // Present both in the 1.x whole-file content and in the 1.2+ marked block.
            $marker = '# Prevent PHP execution in uploads directory';

            if ( file_exists( $htaccess_file ) ) {
                $existing_content = (string) @file_get_contents( $htaccess_file );
                if ( $existing_content !== '' && strpos( $existing_content, $marker ) !== false ) {
                    return;
                }
            }

            $rules = [
                $marker,
                '<FilesMatch "\.(?i:php\d*|phps|phtml|pht|phar|suspected|susp)$">',
                '  <IfModule !mod_authz_core.c>',
                '    Order allow,deny',
                '    Deny from all',
                '  </IfModule>',
                '  <IfModule mod_authz_core.c>',
                '    Require all denied',
                '  </IfModule>',
                '</FilesMatch>',
                '# Disable directory listing',
                'Options -Indexes',
            ];

            if ( ! function_exists( 'insert_with_markers' ) ) {
                require_once ABSPATH . 'wp-admin/includes/misc.php';
            }

            // Appends/updates only Guardian's marked block; other rules in the file are kept.
            $result = insert_with_markers( $htaccess_file, 'Prof Designs Guardian', $rules );

            if ( $result ) {
                prof_guardian_log( '[Guardian] Created .htaccess in uploads directory' );
            } else {
                prof_guardian_log( '[Guardian] Failed to create .htaccess in uploads directory' );
            }
        }

        /**
         * Check if modifications lock is enabled
         *
         * @return bool
         */
        public function isLockModsEnabled(): bool {
            return ! defined( 'PROFDESIGNS_GUARDIAN_LOCK_MODS' ) || (bool) constant( 'PROFDESIGNS_GUARDIAN_LOCK_MODS' );
        }
    }
