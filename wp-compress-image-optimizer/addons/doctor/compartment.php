<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: addons/doctor/compartment.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */














if (!class_exists('wps_ic_doctor_compartment')) {
    abstract class wps_ic_doctor_compartment
    {
        
        const NAME = '';
        
        const TITLE = '';
        
        const SYMPTOMS = '';
        
        const EVENTS = [];
        
        const UNCLAIMED = false;

        



        abstract public function collect(wps_ic_doctor_context $ctx);

        
        public function probe(wps_ic_doctor_context $ctx)
        {
            return [];
        }

        
        protected static function fact($label, $value, $source)
        {
            return ['label' => (string) $label, 'value' => $value, 'source' => (string) $source];
        }

        protected static function verdict($level, $code, $line)
        {
            return ['level' => (string) $level, 'code' => (string) $code, 'line' => (string) $line];
        }

        
        protected static function unavailable($owner)
        {
            return 'unavailable: ' . $owner . ' not loaded';
        }

        
        protected static function relative($path)
        {
            $path = str_replace('\\', '/', (string) $path);
            $root = defined('WP_CONTENT_DIR') ? rtrim(str_replace('\\', '/', WP_CONTENT_DIR), '/') . '/' : '';
            return ($root !== '' && strpos($path, $root) === 0) ? substr($path, strlen($root)) : $path;
        }

        
        protected static function file_state($path, $now)
        {
            if ((string) $path === '' || !@is_file($path)) {
                return null;
            }
            $mtime = (int) @filemtime($path);
            return ['path' => self::relative($path), 'bytes' => (int) @filesize($path), 'mtime' => $mtime, 'age_s' => max(0, (int) $now - $mtime)];
        }

        
        protected static function read_text($path, $max = 256)
        {
            if ((string) $path === '' || !@is_file($path)) {
                return '';
            }
            return trim((string) @file_get_contents($path, false, null, 0, (int) $max));
        }

        
        protected static function read_json($path)
        {
            if ((string) $path === '' || !@is_file($path) || (int) @filesize($path) > 1048576) {
                return null;
            }
            $decoded = json_decode((string) @file_get_contents($path), true);
            return is_array($decoded) ? $decoded : null;
        }

        
        protected static function list_dir($dir, $now)
        {
            $out = [];
            if ((string) $dir === '' || !@is_dir($dir)) {
                return $out;
            }
            $names = @scandir($dir);
            foreach (is_array($names) ? $names : [] as $name) {
                $state = ($name === '.' || $name === '..') ? null : self::file_state(rtrim($dir, '/') . '/' . $name, $now);
                if ($state !== null) {
                    $out[] = $state;
                }
            }
            return $out;
        }

        
        protected static function last_entry(wps_ic_doctor_context $ctx, $event)
        {
            $found = null;
            foreach ($ctx->journal as $entry) {
                if ((string) ($entry['event'] ?? '') === $event && $ctx->entry_is_mine($entry)) {
                    $found = $entry;
                }
            }
            return $found;
        }

        
        protected static function count_entries(wps_ic_doctor_context $ctx, $event)
        {
            $n = 0;
            foreach ($ctx->journal as $entry) {
                if ((string) ($entry['event'] ?? '') === $event && $ctx->entry_is_mine($entry)) {
                    $n++;
                }
            }
            return $n;
        }

        
        protected static function at($time)
        {
            return (int) $time > 0 ? gmdate('Y-m-d H:i:s', (int) $time) . 'Z' : '-';
        }
    }
}
