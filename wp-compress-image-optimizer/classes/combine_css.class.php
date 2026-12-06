<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: classes/combine_css.class.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */


include_once WPS_IC_DIR . 'addons/cdn/cdn-rewrite.php';
include_once WPS_IC_DIR . 'traits/url_key.php';







class wps_ic_combine_css
{

    public static $rewrite;
    public static $site_url;
    public $zone_name;
    public $cssPath;
    public $settings;

    public function __construct()
    {
        $this->cssPath = '';

        self::$rewrite = new wps_cdn_rewrite();
        self::$site_url = site_url();
        $this->settings = get_option(WPS_IC_SETTINGS);

        $this->zone_name = wpc_cdn_host();
    }

    public function pathWalker($path, $find)
    {
        $paths = explode('/', $path);
        $foldersUp = substr_count($find, '../');

        $array = array_splice($paths, 0, -$foldersUp);
        $array = implode('/', $array);

        return $array;
    }



    public function preparePreloads($html, $imagePreloads = null)
    {
        preg_match_all('/<link\s+[^>]*\bhref=(["\'])(.*?)\1[^>]*>/is', $html, $matches);

        $AlreadyLoadedLocaLFonts = [];
        $wpcPreloads = '';
        $wpcPreloadsGenerator = '';

        if (!empty($matches[2])) {
            foreach ($matches[2] as $k => $href) {

                if (strpos($href, '.css') === false && strpos($href, 'fonts.google') === false) {
                    continue;
                }

                
                $cleanHref = explode('?', trim($href));
                $cleanHref = trim($cleanHref[0]);

                if (strpos($cleanHref, self::$site_url) !== false) {
                    
                    
                    
                    continue;
                }
                if (false) {
                    $path = str_replace([self::$site_url, $this->zone_name, 'https:///m:0/a:', 'https://' . $this->zone_name . '/m:0/a:','https:///m:1/a:', 'https://' . $this->zone_name . '/m:1/a:'], '', $cleanHref);
                    $path = urldecode(ltrim($path, '/'));

                    
                    if (preg_match('#^https?://#i', $path)) {
                        continue;
                    }

                    $relativePath = ABSPATH . $path;

                    if (!file_exists($relativePath)) {
                        continue;
                    }

                    $content = @file_get_contents($relativePath);

                    if (!empty($content)) {
                        
                        $cssFilename = basename($href);
                        $cssUrlPath = str_replace($cssFilename, '', $href);

                        
                        $cssPath = str_replace([self::$site_url . '/', 'http://' . $_SERVER['HTTP_HOST'] . '/', 'https://' . $_SERVER['HTTP_HOST'] . '/'], '', $cssUrlPath);
                        $cssPath = rtrim($cssPath, '/');
                        $this->cssPath = self::$site_url . '/' . $cssPath;

                        
                        $css = $this->fixUrlPaths($content);
                        
                        if (!empty($foundFonts)) {
                            $AlreadyLoaded = [];
                            foreach ($foundFonts as $i => $font) {
                                if (!in_array($font, $AlreadyLoaded)) {
                                    $AlreadyLoaded[] = $font;
                                }
                            }
                        }

                        
                        $foundBackgrounds = $this->findBackgrounds($css);
                        if (!empty($foundBackgrounds)) {
                            $AlreadyLoaded = [];
                            foreach ($foundBackgrounds as $i => $bg) {
                                if (!in_array($bg, $AlreadyLoaded)) {
                                    $AlreadyLoaded[] = $bg;
                                    
                                }
                            }
                        }

                    }
                } elseif (strpos($href, 'fonts.google')) {
                    
                    
                } elseif (strpos($href, 'fontawesome.com') && (!class_exists('wps_ic_js_delay_v3') || !wps_ic_js_delay_v3::wpc_own_assets_after_hero())) {
                    if (!in_array($href, $AlreadyLoadedLocaLFonts)) {
                        $AlreadyLoadedLocaLFonts[] = $href;
                        $preload = "<link rel='preload' href='" . $href . "' as='style' />";
                        $wpcPreloads .= $preload;
                    }
                }
            }
        }
        if ($this->is_home_url()) {
            if (!self::$rewrite->is_mobile()) {
                $wpcPreloadsGenerator = self::$rewrite->preload_custom_assets('string', $html, $imagePreloads);
            } else {
                $wpcPreloadsGenerator = self::$rewrite->preload_custom_assetsMobile('string', $html, $imagePreloads);
            }
        }

        return $wpcPreloadsGenerator . $wpcPreloads;
    }


    public function fixUrlPaths($css)
    {
        $css = preg_replace_callback('/url\(([^)]*)\)/i', [$this, 'fixPathsWalker'], $css);

        
        $css = preg_replace_callback('/@import\s+["\']([^"\']+)["\'];?/i', [$this, 'fixImportPaths'], $css);

        return $css;
    }

    public function findBackgrounds($css)
    {
        $pattern = '/(?:background(?:-image)?\s*:\s*url\s*\(\s*([\'"]?)([^)\'"]*)\1\s*\))/i';

        
        preg_match_all($pattern, $css, $matches);

        
        $fontUrls = $matches[2];

        
        $filteredUrls = array_filter($fontUrls, function ($url) {
            return preg_match('/\.(svg|jpeg|jpg|gif|png)\b/', $url);
        });

        
        $filteredUrls = array_filter(array_map(function ($url) {
            return trim($url, '"\'');
        }, $filteredUrls));


        if (!empty($filteredUrls)) {
            return $filteredUrls;
        }

        return false;
    }

    public function is_home_url()
    {
        $home_url = rtrim(home_url(), '/');
        $current_url = wpc_request_scheme() . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        $current_url = rtrim($current_url, '/');
        $current_url = explode('?', $current_url);
        $current_url = $current_url[0];
        $home_url = rtrim($home_url, '/');
        $current_url = rtrim($current_url, '/');

        return $home_url === $current_url;
    }

    public function fixImportPaths($matches)
    {
        if (!empty($matches)) {
            $foundUrls = trim($matches[1]);

            if (strpos($foundUrls, 'data:') !== false) {
                return trim($matches[0]);
            } else {
                $cssPath = $this->cssPath;

                $foundUrls = str_replace(['("', "('", '")', "')"], '', $foundUrls);
                $foundUrls = trim($foundUrls, '()');

                if (strpos($foundUrls, '//') === 0 || strpos($foundUrls, 'http') === 0) {
                    return '@import "' . $foundUrls . '";';
                } else {
                    if (strpos($foundUrls, '../') !== false) {
                        $count = substr_count($foundUrls, '../');
                        $newUrl = $this->moveUpDirectories($this->cssPath, $count);
                        $path = str_replace('../', '', $foundUrls);
                        return '@import "' . $newUrl . $path . '";';
                    } elseif (strpos($foundUrls, './') !== false) {
                        $removeRelative = str_replace('./', '', $foundUrls);
                        return '@import "' . $cssPath . '/' . $removeRelative . '";';
                    } elseif (strpos($foundUrls, '/wp-content') !== false && strpos($foundUrls, '/wp-content') == 0) {
                        return '@import "' . self::$site_url . $foundUrls . '";';
                    } elseif (strpos($foundUrls, '/') === 0) {
                        return '@import "' . $cssPath . $foundUrls . '";';
                    } else {
                        return '@import "' . $cssPath . '/' . $foundUrls . '";';
                    }
                }
            }
        }

        return $matches[0];
    }

    public function moveUpDirectories($url, $upCount = 1)
    {
        
        if (!is_string($url) || $upCount < 0) {
            return false;
        }

        
        $url = rtrim($url, '/');

        
        $urlParts = parse_url($url);

        
        if (!isset($urlParts['path'])) {
            return $url;
        }

        
        $path = explode('/', trim($urlParts['path'], '/'));

        
        $path = array_slice($path, 0, -$upCount);

        
        $urlParts['path'] = '/' . implode('/', $path);

        
        $resultUrl = $urlParts['scheme'] . '://' . $urlParts['host'] . (isset($urlParts['port']) ? ':' . $urlParts['port'] : '') . $urlParts['path'];

        return $resultUrl . '/';
    }

    public function isHtml($string)
    {
        return preg_match("/<[^<]+>/", $string) === 1;
    }

    public function fixControlCharacter($css)
    {
        $css = preg_replace('/^[\pZ\pC]+|[\pZ\pC]+$/u', '', $css);
        return $css;
    }

    public function removeCommentsFromCSS($css)
    {
        
        $cssWithoutComments = preg_replace('#/\*.*?\*/#s', '', $css);
        
        return $cssWithoutComments;
    }

    public function removeCharsetFromCSS($css)
    {
        
        $cssWithoutCharset = preg_replace('/@charset[^;]+;/', '', $css);
        return $cssWithoutCharset;
    }

    public function fixAnimations($css)
    {
        $replacement = 'will-change: transform, opacity;$0';
        $modifiedCss = preg_replace('/\banimation:\s*[^;]+;/i', $replacement, $css);
        $modifiedCss = preg_replace('/\btransition:\s*[^;]+;/i', $replacement, $modifiedCss);
        return $modifiedCss;
    }


    public function rewriteInlineFontFaces($html)
    {
        if (strpos($html, '@font-face') === false) return $html;

        $delivery = wps_cdn_rewrite::font_delivery_policy();
        return preg_replace_callback('/(<style\b[^>]*>)(.*?)(<\/style>)/is', function ($m) use ($delivery) {
            if (strpos($m[2], '@font-face') === false) return $m[0];
            $rewritten = $this->findFontFace($m[2]);
            if ($delivery['zone'] !== '') {
                $rewritten = preg_replace('#/\*.*?\*/#s', '', $rewritten);
                $rewritten = wps_cdn_rewrite::rewrite_fontface_css($rewritten, '', $delivery);
            }
            return $m[1] . $rewritten . $m[3];
        }, $html);
    }


    public function extractFontPreloadLinks($html, $cap = 4)
    {
        $settings = get_option(WPS_IC_SETTINGS);
        $preloadCritFonts = isset($settings['preload-crit-fonts']) ? (string) $settings['preload-crit-fonts'] : '';
        if ($preloadCritFonts === '' && isset($settings['replace-fonts']) && $settings['replace-fonts'] === 'local'
            && apply_filters('wpc_atf_faces_auto', true)) {
            $preloadCritFonts = '1';
        }
        if ($preloadCritFonts !== '1') {
            return [];
        }
        if (strpos($html, '@font-face') === false) return [];

        $found = [];
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $styleMatches)) {
            foreach ($styleMatches[1] as $css) {
                if (strpos($css, '@font-face') === false) continue;
                if (preg_match_all('/@font-face\s*\{([^}]+)\}/is', $css, $faceMatches)) {
                    foreach ($faceMatches[1] as $faceBody) {
                        
                        if (preg_match('/font-family\s*:\s*["\']?([^"\';}]+)/i', $faceBody, $famM)) {
                            if (wpc_css_is_icon_font($famM[1])) {
                                continue;
                            }
                        }
                        if (preg_match('/url\(["\']?([^)"\']+\.woff2)["\']?\)/i', $faceBody, $urlM)) {
                            $url = $urlM[1];
                            if (!in_array($url, $found, true)) {
                                $found[] = $url;
                                if (count($found) >= $cap) break 2;
                            }
                        }
                    }
                }
            }
        }
        
        $links = [];
        if ($found && function_exists('wpc_font_preload_postpaint_tag')) {
            $postpaintTag = wpc_font_preload_postpaint_tag(array_map('esc_url', $found));
            if ($postpaintTag !== '') {
                $links[] = $postpaintTag;
            }
        }
        return (array) apply_filters('wpc_font_preload_links', $links, $html);
    }

    public function findFontFace($css)
    {
        
        $settings = get_option(WPS_IC_SETTINGS);
        $textFontDisplay = !empty($settings['font-display']) ? $settings['font-display'] : 'smart';
        
        
        
        $textFontDisplayRaw = $textFontDisplay;
        if (function_exists('wpc_font_display_effective')) {
            $textFontDisplay = wpc_font_display_effective($textFontDisplay);
        }
        $iconFontDisplay = function_exists('wpc_icon_font_display_effective') ? wpc_icon_font_display_effective($settings['icon-font-display'] ?? '') : 'block';

        return preg_replace_callback('/@font-face\s*{[^}]+}/sim', function ($fontface) use ($textFontDisplay, $textFontDisplayRaw, $iconFontDisplay) {
            
            
            
            
            if ($textFontDisplayRaw === 'off' || $textFontDisplay === 'off') { return $fontface[0]; }
            $fontFamily = $fontStyle = $fontWeight = $woffUrl = '';
            $urlFound = false;

            
            if (preg_match('/url\((["\']?)([^)]+\.(woff2?))\1\)/si', $fontface[0], $matchesWoffUrl)) {
                $woffUrl = $matchesWoffUrl[2];
                $urlFound = true;
            }

            
            if (preg_match('/font-family\s*:\s*([^;]+);/si', $fontface[0], $matchesFontFamily)) {
                $fontFamily = "font-family: " . $matchesFontFamily[1] . ";";
            }
            if (preg_match('/font-style\s*:\s*([^;]+);/si', $fontface[0], $matchesStyle)) {
                $fontStyle = 'font-style: ' . $matchesStyle[1] . ';';
            }
            if (preg_match('/font-weight\s*:\s*([^;]+);/si', $fontface[0], $matchesWeight)) {
                $fontWeight = 'font-weight: ' . $matchesWeight[1] . ';';
            }

            if ($urlFound) {
                $format = strpos($woffUrl, '.woff2') !== false ? 'woff2' : 'woff';
                $faceBody = (string) preg_replace('/^@font-face\s*\{|\}\s*$/i', '', $fontface[0]);
                foreach (['/font-family\s*:\s*[^;]+;/si', '/font-style\s*:\s*[^;]+;/si', '/font-weight\s*:\s*[^;]+;/si'] as $ownDeclaration) {
                    $faceBody = (string) preg_replace($ownDeclaration, '', $faceBody, 1);
                }
                $faceBody = (string) preg_replace('/(?<![-\w])font-display\s*:[^;}]*(?:;|$)/i', '', $faceBody);
                $faceBody = (string) preg_replace('/(?<![-\w])src\s*:\s*(?:[^;()]|\([^)]*\))*(?:;|$)/i', '', $faceBody);
                $faceBody = trim($faceBody, "; \t\r\n");
                $otherDescriptors = $faceBody === '' ? '' : $faceBody . ';';

                
                
                
                
                
                
                
                
                $fontDisplayValue = $textFontDisplay;
                $familyRaw = isset($matchesFontFamily[1]) ? strtolower(trim($matchesFontFamily[1])) : '';
                $declaredDisplay = preg_match('/font-display\s*:\s*([a-z-]+)/i', $fontface[0], $declaredMatch) ? strtolower($declaredMatch[1]) : '';
                if (wpc_css_is_icon_font($familyRaw)) {
                    $fontDisplayValue = $iconFontDisplay;
                } elseif (function_exists('wpc_font_display_site_kept') && wpc_font_display_site_kept($textFontDisplayRaw)) {
                    $fontDisplayValue = $declaredDisplay;
                } elseif ($familyRaw !== '' && function_exists('wpc_font_display_effective')) {
                    
                    
                    
                    $familyDisplay = function_exists('wpc_font_display_on_page') ? wpc_font_display_on_page($textFontDisplayRaw, trim($familyRaw, " \t\"'"), $declaredDisplay) : wpc_font_display_effective($textFontDisplayRaw, trim($familyRaw, " \t\"'"));
                    if (in_array($familyDisplay, ['swap', 'block', 'auto', 'optional', 'fallback'], true)) {
                        $fontDisplayValue = $familyDisplay;
                    }
                }

                $fontDisplayDeclaration = $fontDisplayValue === '' ? '' : "font-display:{$fontDisplayValue};";
                return "@font-face{{$fontFamily}{$fontStyle}{$fontWeight}{$otherDescriptors}{$fontDisplayDeclaration}src:url(\"$woffUrl\") format(\"$format\");}";
            } else {
                return $fontface[0];
            }
        }, $css);
    }

    public function findFonts($css)
    {
        
        $pattern = '/url\(([^)]+)\)/si';

        
        preg_match_all($pattern, $css, $matches);

        
        $fontUrls = $matches[1];

        
        $filteredUrls = array_filter($fontUrls, function ($url) {
            return preg_match('/\.(woff2)\b/', $url);
        });

        
        $filteredUrls = array_filter(array_map(function ($url) {
            return trim($url, '"\'');
        }, $filteredUrls));


        if (!empty($filteredUrls)) {
            return $filteredUrls;
        }

        return false;
    }

    public function figurePreloadType($preloadUrl)
    {
        $type = '';
        $extra = '';
        $ext = pathinfo($preloadUrl, PATHINFO_EXTENSION);
        switch ($ext) {
            case 'css':
                $as = 'style';
                $type = 'text/css';
                break;
            case 'js':
                $as = 'script';
                $type = 'text/javascript';
                break;
            case 'woff':
            case 'woff2':
            case 'ttf':
            case 'otf':
                $extra = 'crossorigin';
                $as = 'font';
                if ($ext == 'woff') {
                    $type = 'font/woff';
                } else if ($ext == 'woff2') {
                    $type = 'font/woff2';
                } else {
                    $type = 'font/' . $ext;
                }
                break;
            case 'jpg':
            case 'jpeg':
            case 'png':
            case 'gif':
            case 'webp':
            case 'svg':
                $as = 'image';
                if ($ext == 'jpg' || $ext == 'jpeg') {
                    $type = 'image/jpg';
                } else if ($ext == 'gif') {
                    $type = 'image/gif';
                } else if ($ext == 'png') {
                    $type = 'image/png';
                } else if ($ext == 'webp') {
                    $type = 'image/webp';
                } else if ($ext == 'svg') {
                    $type = 'image/svg+xml';
                } else if ($ext == 'avif') {
                    $type = 'image/avif';
                }
                break;
            default:
                $as = '';
                break;
        }

        return ['as' => $as, 'type' => $type, 'extra' => $extra];
    }

    public function minifyCSS($css)
    {
        
        $css = str_replace(': ', ':', $css);

        
        $css = str_replace(["\r\n", "\r", "\n", "\t", '  ', '    ', '    '], '', $css);

        $css = preg_replace('/\/\*(.*?)\*\//s', '', $css); 
        $css = preg_replace('/\s+/', ' ', $css); 
        $css = preg_replace('/\s?([,:;{}])\s?/', '$1', $css); 
        $css = preg_replace('/;}/', '}', $css); 

        return $css;
    }

    public function lazyFontawesome($html)
    {
        if (class_exists('wps_ic_js_delay_v3') && wps_ic_js_delay_v3::wpc_own_assets_after_hero()) {
            return $html;
        }
        preg_match_all('~<link\b' . WPC_CSS_TAG_ATTRIBUTES . '>~i', $html, $matches);

        if (!empty($matches[0])) {
            $seen = [];
            foreach ($matches[0] as $tag) {
                if (wpc_css_opt_out($tag)) {
                    continue;
                }
                preg_match('/\brel=(["\'])(.*?)\1/i', $tag, $relMatch);
                preg_match('/\bhref=(["\'])(.*?)\1/i', $tag, $hrefMatch);

                $rel  = $relMatch[2] ?? '';
                $href = $hrefMatch[2] ?? '';

                if (
                    strtolower($rel) === 'stylesheet' &&
                    (
                        strpos($href, 'fontawesome.com') !== false ||
                        strpos($href, 'font-awesome') !== false
                    )
                ) {
                    
                    if (isset($seen[$href])) {
                        $replacement = '';
                    } else {
                        $seen[$href] = true;
                        $replacement = "<link rel='preload' href='" . $href . "' as='style' media='all' onload=\"this.onload=null;this.rel='stylesheet'\" />";
                    }
                    $new = preg_replace('/' . preg_quote($tag, '/') . '/', $replacement, $html, 1);
                    if (is_string($new)) {
                        $html = $new;
                    }
                }
            }
        }

        return $html;
    }

    public function fixPathsWalker($matches)
    {

        if (!empty($matches)) {
            $foundUrls = trim($matches[1]);

            if (strpos($foundUrls, 'data:') !== false) {
                return trim($matches[0]);
            } else {

                $cssPath = $this->cssPath;

                $foundUrls = str_replace('("', '', $foundUrls);
                $foundUrls = str_replace("('", '', $foundUrls);
                $foundUrls = str_replace('")', '', $foundUrls);
                $foundUrls = str_replace("')", '', $foundUrls);

                
                $foundUrls = rtrim($foundUrls, ')');
                $foundUrls = ltrim($foundUrls, '(');
                $foundUrls = trim($foundUrls);

                
                if (strpos($foundUrls, '//') === 0 || strpos($foundUrls, 'http') === 0) {
                    
                    return 'url("' . $foundUrls . '")';
                } else {

                    
                    $foundUrls = rtrim($foundUrls, ')');
                    $foundUrls = ltrim($foundUrls, '(');


                    if (strpos($foundUrls, '../') !== false) {
                        $count = substr_count($foundUrls, '../');

                        

                        $newUrl = $this->moveUpDirectories($this->cssPath, $count);
                        $path = str_replace('../', '', $foundUrls);

                        
                        
                        return 'url("' . $newUrl . $path . '")';
                        
                    } elseif (strpos($foundUrls, './') !== false) {

                        
                        $foundUrls = ltrim($foundUrls, '(');
                        $foundUrls = rtrim($foundUrls, ')');

                        
                        $removeRelative = str_replace('./', '', $foundUrls);

                        
                        return 'url("' . $this->cssPath . '/' . $removeRelative . '")';
                    } elseif (strpos($foundUrls, '/wp-content') !== false && strpos($foundUrls, '/wp-content') == 0) {

                        $foundUrls = str_replace('("', '', $foundUrls);
                        $foundUrls = str_replace("('", '', $foundUrls);
                        $foundUrls = str_replace('")', '', $foundUrls);
                        $foundUrls = str_replace("')", '', $foundUrls);
                        return 'url("' . self::$site_url . $foundUrls . '")';
                    } elseif (strpos($foundUrls, '/') === 0) {
                        
                        return 'url("' . $cssPath . $foundUrls . '")';
                    } else {

                        return 'url("' . $cssPath . '/' . $foundUrls . '")';
                    }
                }
            }
        }

        return $matches[0];
    }

    public function replaceCSS($matches)
    {
        if (!empty($matches)) {
            $foundUrls = trim($matches[1]);

            if (strpos($foundUrls, 'data:') !== false) {
                return 'url("' . $foundUrls . '")';
            } else {
                return '';
            }
        }

        return $matches[0];
    }
}
