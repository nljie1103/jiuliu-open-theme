<?php
/** Static UI 2.0 release contracts. */
$root = dirname(__DIR__);
$checks = [];
$assert = static function (bool $ok, string $name) use (&$checks): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$name}\n");
        exit(1);
    }
    $checks[] = $name;
};
$read = static fn(string $path): string => (string) file_get_contents($root . '/' . $path);

$assert(is_file($root . '/inc/theme/ui.php'), 'UI helper exists');
$assert(is_file($root . '/assets/css/ui2.css'), 'UI stylesheet exists');
$assert(is_file($root . '/assets/js/ui2.js'), 'UI interaction script exists');
$assert(is_file($root . '/LICENSE'), 'GPL license exists');
$assert(str_contains($read('style.css'), 'GPL-2.0-or-later'), 'theme header declares GPL');
$assert(str_contains($read('header.php'), 'jl-search-panel'), 'search overlay is rendered');
$assert(str_contains($read('footer.php'), 'jl-mobile-bottom'), 'mobile navigation is rendered');
$assert(str_contains($read('template-parts/post-card.php'), 'jl-post-card'), 'post card component is rendered');
$assert(str_contains($read('template-user-center.php'), 'jl-user-shell'), 'user center component is rendered');
$assert(str_contains($read('archive-shop_product.php'), 'jl-product'), 'product card component is rendered');
$assert(str_contains($read('archive-forum_post.php'), 'jl-forum-row'), 'forum row component is rendered');
$assert(str_contains($read('assets/css/ui2.css'), '.jl-dark'), 'dark mode styles exist');
$assert(str_contains($read('assets/css/ui2.css'), '@media(max-width:680px)'), 'mobile responsive styles exist');
$assert(str_contains($read('assets/css/ui2.css'), 'prefers-reduced-motion'), 'reduced motion support exists');
$assert(str_contains($read('inc/theme/ui.php'), 'function jl_ui_icon'), 'independent icon helper exists');

echo 'PASS: ' . count($checks) . " UI contracts\n";
