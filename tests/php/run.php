<?php
/**
 * Small unit tests for the pure helpers (no WordPress needed): php tests/php/run.php
 */

define( 'ABSPATH', __DIR__ . '/' );
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $s ) ) );
}
require dirname( __DIR__, 2 ) . '/search-console-yar/includes/data.php';

$fail = 0;
function t( $name, $got, $want ) {
	global $fail;
	if ( $got !== $want ) {
		$fail++;
		echo "FAIL {$name}: got " . var_export( $got, true ) . ', want ' . var_export( $want, true ) . "\n";
	}
}

// Paths: same rule as wpPath_() in the sheet.
t( 'full url', scyar_norm_path( 'https://example.ir/%D8%A2%D9%85%D9%88%D8%B2%D8%B4-%D8%B3%D8%A6%D9%88/' ), '/آموزش-سئو' );
t( 'decoded', scyar_norm_path( 'https://www.example.ir/آموزش-سئو/?utm=1#x' ), '/آموزش-سئو' );
t( 'home', scyar_norm_path( 'https://example.ir/' ), '/' );
t( 'case', scyar_norm_path( '/Blog/SEO/' ), '/blog/seo' );
t( 'no slash', scyar_norm_path( 'shop' ), '/shop' );

// Query in content: 2 exact, 1 all words, 0 missing; Arabic ي/ك and ZWNJ are normalized.
$norm = scyar_norm_text( '<h2>آموزش سئو</h2><p>سئو تکنیکال برای سایت‌های فروشگاهی مهم است. كتاب</p>' );
t( 'exact', scyar_query_in( 'آموزش سئو', $norm ), 2 );
t( 'words', scyar_query_in( 'سئو سایت', $norm ), 1 );
t( 'missing', scyar_query_in( 'بک لینک', $norm ), 0 );
t( 'arabic kaf', scyar_query_in( 'کتاب', $norm ), 2 );
t( 'zwnj', scyar_query_in( 'سایت های فروشگاهی', $norm ), 2 );

t( 'closed done', scyar_is_closed( '✅ انجام شد' ), true );
t( 'closed rejected', scyar_is_closed( '🚫 رد شد' ), true );
t( 'open', scyar_is_closed( '🔁 بررسی دوباره' ), false );

echo $fail ? "{$fail} failed\n" : "all tests passed\n";
exit( $fail ? 1 : 0 );
