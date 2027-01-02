<?php
/**
 * The rows of a staging copy this site makes of itself, on a real database
 * (AB_MCP_Own_Copy_Rows): afterwards every table of the copy holds what that
 * of this site holds, byte for byte (CHECKSUM TABLE), but for its own address,
 * folder and prefix, and with those of this site for them again it is the
 * same (AB_MCP_Own_Copy_Values::back()), without what is of this site alone
 * (OwnCopyLeftTest); and this site is as it was.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Own_Copy as Copy;
use AB_MCP_Own_Copy_Check as Check;
use AB_MCP_Own_Copy_Db as Db;
use AB_MCP_Own_Copy_Disk;
use AB_MCP_Own_Copy_Rows as Rows;
use AB_MCP_Own_Copy_Values as Values;
use AB_MCP_Sync_Canon;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WP_User;

require_once __DIR__ . '/support/trait-own-copy-helpers.php';
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-rows.php';

final class OwnCopyRowsTest extends TestCase {

	use OwnCopyHelpers;

	/** Rows that take three windows. */
	private const MANY = 2 * Rows::ROWS + 500;

	/* ------------------------------------------------------------ helpers */

	/** Rows 0 to $count - 1 for a table: $values says what stands in them, n is the number. */
	private static function many( string $table, string $values, int $count = self::MANY ): void {
		$ten = '( SELECT 0 AS d UNION ALL SELECT ' . implode( ' UNION ALL SELECT ', range( 1, 9 ) ) . ' )';
		self::sql( "INSERT INTO `$table` SELECT $values FROM ( SELECT a.d + 10 * b.d + 100 * c.d + 1000 * e.d AS n FROM $ten a, $ten b, $ten c, $ten e ) AS numbers WHERE n < $count ORDER BY n" );
	}

	/** Whether the database is MySQL, from this version on. */
	private static function is_mysql( int $from = 0 ): bool {
		$version = (string) self::one( 'SELECT VERSION()' );
		return false === stripos( $version, 'mariadb' ) && (int) $version >= $from;
	}

	/** The rows an order says it has of this table, null where it is at another. */
	private static function rows_of( array $at, string $table ): ?int {
		return $table === ( $at['table'] ?? '' ) ? $at['here']['rows'] ?? null : null;
	}

	/** The options and what accounts have that stay away, as written out here; the settings of AlphaBridge go in part. */
	private const AWAY = '/^(?:_transient_.*|_site_transient_.*|cron|recovery_keys|(?:(?:auth|secure_auth|logged_in|nonce)_(?:key|salt))|secret_key|session_tokens|_application_passwords|ab_mcp_(?!tool_state$|sync_copy$|sync_copy_mark$|copy_consent$).*)$/Dis';

	/** What a table holds; of the options all but the row of the order, which goes on while it is copied. */
	private static function held( string $table ) {
		global $wpdb;
		if ( 'options' === substr( $table, -7 ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT option_id, HEX( option_name ), HEX( option_value ), autoload FROM `$table` WHERE option_name <> %s ORDER BY option_id", Copy::OPTION ), ARRAY_N ); // phpcs:ignore WordPress.DB -- a name of the list.
		}
		return $wpdb->get_row( "CHECKSUM TABLE `$table`", ARRAY_N )[1]; // phpcs:ignore WordPress.DB -- a name of the list.
	}

	/** Every table of the copy is made like that of this site and holds what it does, once what is the copy's own is that of this site again. What the copy says otherwise: table, column, value here, value there. */
	private static function assert_same(): array {
		global $wpdb;
		$own = self::names( $wpdb->prefix );
		self::assertCount( count( $own ) + 1, self::names( 'abs' ) );
		$other = array();
		foreach ( $own as $table ) {
			$copy = 'abs1_' . substr( $table, strlen( $wpdb->prefix ) );
			self::assertSame( self::made( $table ), self::made( $copy ), $table );
			if ( 0 === strpos( $table, $wpdb->prefix . 'ab_mcp_' ) ) {
				self::assertSame( '0', self::one( "SELECT COUNT(*) FROM `$copy`" ), $table );
				continue;
			}
			if ( self::held( $table ) !== self::held( $copy ) ) {
				array_push( $other, ...self::assert_same_the_way_back( $table, $copy ) );
			}
		}
		return $other;
	}

	/** One table, value by value. */
	private static function assert_same_the_way_back( string $table, string $copy ): array {
		global $wpdb;
		$columns = $wpdb->get_results( $wpdb->prepare( 'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, CHARACTER_SET_NAME AS charset FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION', $table ), ARRAY_A );
		$columns = array_map( static fn( array $column ): array => array( 'charset' => (string) $column['charset'], 'max' => null ) + $column, $columns );
		$rows    = static function ( string $from ) use ( $wpdb, $columns ): array {
			$read = array_map( static fn( array $column ): string => '' === $column['charset'] ? "CAST( `{$column['name']}` AS BINARY )" : "CONVERT( `{$column['name']}` USING binary )", $columns );
			$rows = $wpdb->get_results( 'SELECT ' . implode( ', ', array_map( static fn( string $one, int $n ): string => "$one AS v$n", $read, array_keys( $read ) ) ) . " FROM `$from` ORDER BY 1, 2", ARRAY_N ); // phpcs:ignore WordPress.DB -- names of the list.
			$by   = array_search( array( 'options' => 'option_name', 'usermeta' => 'meta_key' )[ (string) preg_replace( '/^.*_/', '', $from ) ] ?? '', array_column( $columns, 'name' ), true );
			return array_values( array_filter( $rows, static fn( array $row ): bool => false === $by || 1 !== preg_match( self::AWAY, (string) $row[ $by ] ) ) );
		};
		$live    = $rows( $table );
		$there   = $rows( $copy );
		$count   = array( 'changed' => 0, 'kept' => 0 );
		$back    = self::values()->back();
		self::assertCount( count( $live ), $there, $table );
		$other = array();
		foreach ( $live as $n => $row ) {
			self::assertSame( array_map( 'bin2hex', array_map( 'strval', $row ) ), array_map( 'bin2hex', array_map( 'strval', $back->row( $table, $columns, $there[ $n ], $count ) ) ), "$table, $n" );
			foreach ( array_keys( array_diff_assoc( array_map( 'strval', $row ), array_map( 'strval', $there[ $n ] ) ) ) as $c ) {
				$other[] = array( $table, $columns[ $c ]['name'], $row[ $c ], $there[ $n ][ $c ] );
			}
		}
		return $other;
	}

	/** What the order of the copy changes. */
	private static function values( string $name = 'staging' ): Values {
		global $wpdb;
		return new Values( array( 'address' => self::address(), 'folders' => array( ABSPATH, (string) realpath( ABSPATH ) ), 'prefix' => $wpdb->prefix, 'options' => $wpdb->options, 'usermeta' => $wpdb->usermeta ), $name, 'abs1_' );
	}

	/** An option of this site, as its row has it. */
	private function option( string $name, string $value ): void {
		self::assertSame( 1, $GLOBALS['wpdb']->replace( $GLOBALS['wpdb']->options, array( 'option_name' => $name, 'option_value' => $value, 'autoload' => 'off' ) ) );
		$this->undo[] = static fn() => $GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => $name ) );
	}

	/** The statements that match, as they are sent. */
	private function listen( string $pattern, array &$sent ): void {
		$this->filter( 'query', static function ( string $sql ) use ( $pattern, &$sent ): string {
			if ( 1 === preg_match( $pattern, $sql ) ) {
				$sent[] = $sql;
			}
			return $sql;
		} );
	}

	/* ------------------------------------------------- what the copy holds */

	public function testEveryTableHoldsWhatThatOfThisSiteHoldsAndLiveStaysAsItIs(): void {
		global $wpdb;
		$post         = wp_insert_post( wp_slash( array( 'post_title' => 'Grüsse 😀 "quoted" \\ back % %s', 'post_content' => "two\nlines\0", 'post_status' => 'publish' ) ) );
		$this->undo[] = static fn() => wp_delete_post( $post, true );
		update_post_meta( $post, 'it_serialized', array( 'ü' => '😀', 'path' => 'C:\\\\new' ) );
		$table = $this->own( 'it_plugin', '( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(191), KEY (name) ) ENGINE=MyISAM' );
		self::many( $table, 'n + 1, MD5( n )' );
		self::at_rows();
		$before  = self::live();
		$figures = self::copied();
		self::assertSame( $before, self::live() );
		self::assert_same();
		$count = 0;
		foreach ( self::names( $wpdb->prefix ) as $name ) {
			$count += (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$name`" ); // phpcs:ignore WordPress.DB -- a name of the list.
		}
		self::assertSame( $count, $figures['rows'], 'read, whether they go or not' );
		self::assertGreaterThan( 32 * self::MANY, $figures['bytes'] );
		self::assertArrayNotHasKey( 'replaced', $figures );
	}

	public function testTextAndBytesAreTheSameInEveryCharacterSet(): void {
		$table = $this->own( 'it_größe', "( id INT NOT NULL PRIMARY KEY, `größe 日` TEXT CHARACTER SET latin1, `a``b` LONGTEXT CHARACTER SET utf8mb4, `50% %s 'of' \"it\" \\\\` VARCHAR(20) CHARACTER SET ucs2, old TEXT CHARACTER SET ascii, kanji VARCHAR(20) CHARACTER SET sjis, three TEXT CHARACTER SET utf8mb3, b LONGBLOB, c BINARY(8), d VARBINARY(20), e CHAR(6) )" );
		$every = implode( '', array_map( static fn( int $n ): string => sprintf( '%02x', $n ), range( 0, 255 ) ) );
		// Half a pair of UTF-16 in UTF-8: MariaDB and MySQL 5.7 take it, MySQL 8 does not.
		$half  = self::is_mysql( 8 ) ? '' : 'eda080';
		self::sql( "INSERT INTO `$table` VALUES ( 1, _latin1 X'$every', _utf8mb4 X'f09f98805c2725220a0d00$half', _ucs2 X'006100fc', _ascii X'80ff00', _sjis X'955c', _utf8mb3 X'c3bce697a5', X'$every', X'6100', X'00ff00', 'ab  ' )" );
		self::sql( "INSERT INTO `$table` VALUES ( 2, '', '', '', '', '', '', '', '', '', '' ), ( 3, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL )" );
		self::at_rows();
		self::copied();
		self::assert_same();
	}

	public function testEveryKindOfColumnKeepsItsValue(): void {
		global $wpdb;
		$table = $this->own(
			'it_kinds',
			"( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, js JSON, twice INT GENERATED ALWAYS AS ( ye + 1 ) VIRTUAL, fl FLOAT, db DOUBLE, de DECIMAL(40,20), bi BIT(12), bb BIT(64),
				da DATE, dt DATETIME(6), ts TIMESTAMP(3) NULL, ti TIME(3), ye YEAR, text VARCHAR(50) GENERATED ALWAYS AS ( CONCAT( de, 'ü' ) ) STORED, en ENUM('a','ü','2'), se SET('a','b','c'), ge GEOMETRY, tx TEXT, nn VARCHAR(5) NOT NULL DEFAULT 'x' )"
		);
		$other = self::another();
		$this->undo[] = static fn() => $other->close();
		$other->query( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,ALLOW_INVALID_DATES', time_zone = '+00:00'" );
		$columns = 'id, js, fl, db, de, bi, bb, da, dt, ts, ti, ye, en, se, ge, tx, nn';
		foreach ( array(
			"0, '{\"a\": \"ü😀\"}', 1.23456789, 0.1e0 + 0.2e0, '12345678901234567890.12345678901234567891', b'101010101010', ~0, '0000-00-00', '2026-02-31 10:11:12.123456', '2026-10-25 00:30:00.5', '-838:59:58.999', 0, 'ü', 'a,c', ST_GeomFromText( 'POINT(1 2)', 4326 ), '', ''",
			"7, NULL, -3.4e38, 1.7976931348623157e308, '-0.00000000000000000001', 0, 0, '2026-00-00', '0000-00-00 00:00:00', '2026-10-25 01:30:00.5', '00:00:00.001', 2026, 'not one of them', '', NULL, NULL, '0'",
			"18446744073709551615, '[]', 1e-38, 5e-324, NULL, NULL, 1, NULL, NULL, '0000-00-00 00:00:00', NULL, NULL, NULL, NULL, NULL, 'NULL', 'NULL'",
		) as $values ) {
			self::assertSame( 1, $other->query( "INSERT INTO `$table` ( $columns ) VALUES ( $values )" ), $other->last_error ); // phpcs:ignore WordPress.DB -- values of this case.
		}
		self::at_rows();
		$settings     = 'SELECT CONCAT( @@SESSION.sql_mode, @@SESSION.time_zone, @@SESSION.lock_wait_timeout )';
		$was          = $wpdb->get_row( 'SELECT @@SESSION.sql_mode, @@SESSION.time_zone', ARRAY_N );
		$this->undo[] = static fn() => self::sql( "SET SESSION sql_mode = '$was[0]', time_zone = '$was[1]'" );
		self::sql( "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'" );
		$before = $wpdb->get_var( $settings );
		self::copied();
		self::assertSame( $before, $wpdb->get_var( $settings ), 'the connection is as it was' );
		self::assert_same();
	}

	public function testATableIsReadInTheOrderOfItsKeyWhereThatOneOrdersItsRows(): void {
		$with    = array(
			'it_pair'  => array( '( a INT NOT NULL, b SMALLINT NOT NULL, t VARCHAR(20), PRIMARY KEY (a,b) )', 'n DIV 7, n MOD 7 - 3, n' ),
			'it_text'  => array( '( k VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY )', "CONCAT( ELT( 1 + n MOD 4, 'ü', 'U', '😀', '_%' ), n )" ),
			'it_latin' => array( '( k VARCHAR(50) CHARACTER SET latin1 NOT NULL PRIMARY KEY )', "CONCAT( 'ß', n )" ),
			'it_bytes' => array( '( k BINARY(16) NOT NULL PRIMARY KEY )', 'UNHEX( MD5( n ) )' ),
			'it_big'   => array( '( k BIGINT UNSIGNED NOT NULL PRIMARY KEY )', '18446744073709551615 - n' ),
			'it_when'  => array( '( n INT, at DATETIME NOT NULL, price DECIMAL(30,10) NOT NULL, UNIQUE KEY (at, price) )', "n, IF( n < 9, '0000-00-00 00:00:00', '2026-01-01' + INTERVAL n DIV 5 SECOND ), n / 3" ),
		);
		$without = array(
			'it_enum'   => array( "( e ENUM('b','a') NOT NULL, n INT NOT NULL, PRIMARY KEY (e, n) )", '1 + n MOD 2, n' ),
			'it_prefix' => array( '( t VARCHAR(20) NOT NULL, PRIMARY KEY (t(5)) )', "CONCAT( LPAD( n, 5, '0' ), 'x' )" ),
			'it_null'   => array( '( n INT, t CHAR(9), UNIQUE KEY (n), KEY (t) )', 'IF( n MOD 900 = 0, NULL, n ), n MOD 3' ),
			'it_none'   => array( '( n INT, t CHAR(9), KEY (n, t) )', "n MOD 5, 'same'" ),
		);
		foreach ( $with + $without as $name => list( $made, $values ) ) {
			self::many( $this->own( $name, $made ), $values );
		}
		$sent = array();
		$this->listen( '/^SELECT (?!COUNT).* FROM `\w+it_\w+`.* LIMIT /s', $sent );
		self::at_rows();
		self::copied();
		self::assert_same();
		self::assertNotSame( array(), $sent );
		$by_count = array();
		foreach ( $sent as $sql ) {
			preg_match( '/FROM `\w+?_(it_\w+)`/', $sql, $of );
			$by_count[ $of[1] ] = ( $by_count[ $of[1] ] ?? false ) || false !== strpos( $sql, ' OFFSET ' );
		}
		self::assertEqualsCanonicalizing( array_keys( $without ), array_keys( array_filter( $by_count ) ) );
		self::assertEqualsCanonicalizing( array_keys( $with + $without ), array_keys( $by_count ) );
	}

	/** Bytes a text cannot hold: into a column by the file of a table of bytes. */
	private function broken( string $key, string $charset, string $engine = 'MyISAM' ): string {
		$table = $this->own( 'it_broken', "( id INT NOT NULL, t LONGTEXT CHARACTER SET $charset, $key ) ENGINE=$engine" );
		$bytes = $this->own( 'zz_bytes', "( id INT NOT NULL, t LONGBLOB, $key ) ENGINE=MyISAM" );
		self::sql( "INSERT INTO `$bytes` VALUES ( 1, REPEAT( 'a', 600000 ) ), ( 2, REPEAT( 'b', 600000 ) ), ( 3, X'61ff62' ), ( 4, X'f09f9880c3bc' ), ( 5, X'e282c3bceda080' )" );
		self::sql( "FLUSH TABLES `$table`, `$bytes`" );
		// In CI the database runs in a container, and its folder is that one of the machine.
		$dir = rtrim( (string) ( getenv( 'AB_IT_DB_FILES' ) ?: $GLOBALS['wpdb']->get_var( 'SELECT @@datadir' ) ), '/' ) . '/' . DB_NAME . '/';
		self::assertTrue( is_writable( $dir ), 'AB_IT_DB_FILES names the folder of the database' );
		foreach ( array( '.MYD', '.MYI' ) as $end ) {
			self::assertTrue( copy( $dir . $bytes . $end, $dir . $table . $end ) );
		}
		self::sql( "FLUSH TABLES `$table`" );
		self::sql( "DROP TABLE `$bytes`" );
		return $table;
	}

	/** The server makes one sign of each; where one does not, the worker does. */
	#[TestWith( array( 'PRIMARY KEY (id)', 'utf8mb4', false ) )]
	#[TestWith( array( 'KEY (id)', 'utf8mb4', true ) )]
	#[TestWith( array( 'KEY (id)', 'utf8mb3', false ) )]
	#[TestWith( array( 'PRIMARY KEY (id)', 'utf8mb3', true ) )]
	public function testEachByteNoTextHoldsIsOneQuestionMarkAndIsCounted( string $key, string $charset, bool $by_hand ): void {
		global $wpdb;
		$table = $this->broken( $key, $charset );
		$three = 'utf8mb3' === $charset;
		self::at_rows();
		$before = self::live();
		if ( $by_hand ) {
			$this->filter( 'query', static fn( string $sql ): string => false !== strpos( $sql, ' USING utf8mb' ) ? 'SELECT NULL' : $sql );
		}
		self::assertSame( array( 'count' => $three ? 3 : 2, 'table' => $table ), self::copied()['replaced'] );
		self::assertSame( $before, self::live() );
		self::assertSame(
			array( array( '1', '600000', null ), array( '2', '600000', null ), array( '3', '3', '613F62' ), array( '4', '6', $three ? '3F3F3F3FC3BC' : 'F09F9880C3BC' ), array( '5', '7', self::is_mysql( 8 ) ? '3F3FC3BC3F3F3F' : '3F3FC3BCEDA080' ) ),
			$wpdb->get_results( 'SELECT id, LENGTH( t ), IF( id > 2, HEX( t ), NULL ) FROM abs1_it_broken ORDER BY id', ARRAY_N )
		);
	}

	public function testWhereEvenThatIsNotTakenTheCopyGoes(): void {
		$table = $this->broken( 'PRIMARY KEY (id)', 'sjis' );
		self::at_rows();
		$this->filter( 'query', static fn( string $sql ): string => false !== strpos( $sql, ' USING sjis' ) ? 'SELECT NULL' : $sql );
		$at = self::stops( 'write' );
		self::assertSame( array( $table, 1300 ), array( $at['table'], $at['error'] ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/* ------------------------------- the address, the folder and the prefix */

	/** To the takeover a fresh copy is what this site is, but for values with an object or the folder in them. */
	public function testTheWholeSiteIsInTheCopyUnderItsOwnAddressAndTheWayBackGivesItsBytes(): void {
		global $wpdb;
		$url          = self::address();
		$folder       = ABSPATH;
		$post         = wp_insert_post( wp_slash( array( 'post_title' => "Grüsse $url", 'post_status' => 'publish', 'post_content' => "<!-- wp:image {\"url\":\"$url/a.jpg\"} --><img src=\"$url/a.jpg\" srcset=\"$url/a.jpg 1x, $url/b.jpg 2x\"><!-- /wp:image --><a href=\"$url/wp-login.php?redirect_to=" . rawurlencode( "$url/wp-admin/" ) . '&amp;reauth=1">' ) ) );
		$this->undo[] = static fn() => wp_delete_post( $post, true );
		update_post_meta( $post, '_elementor_data', wp_slash( (string) wp_json_encode( array( array( 'id' => 'a1', 'settings' => array( 'url' => "$url/a.jpg" ) ) ) ) ) );
		update_post_meta( $post, 'it_list', array( 'ü' => "$url/ü", 'in' => serialize( array( "$url/" ) ) ) );
		$this->option( 'it_object', serialize( (object) array( 'url' => "$url/ü", 'dir' => "{$folder}wp-content/cache/" ) ) );
		$this->option( 'it_folder', "{$folder}wp-content/x.log" );
		$this->option( 'it_broken', 'a:1:{i:0;s:3:"' . $url . '";}' );
		self::at_rows();
		$before  = self::live();
		$figures = self::copied();
		self::assertSame( $before, self::live() );
		$other = self::assert_same();
		self::assertSame( count( $other ), $figures['changed'] );
		self::assertSame( array( 'count' => 1, 'table' => $wpdb->options ), $figures['kept'] );
		$ctx  = AB_MCP_Sync_Canon::context( array( $url, "$url/staging" ), static fn() => false );
		$form = static function ( string $raw ) use ( $ctx ): string {
			$acc = AB_MCP_Sync_Canon::acc();
			return (string) AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'post', 'x' ) );
		};
		$seen = array();
		foreach ( $other as list( $table, $column, $live, $copy ) ) {
			if ( in_array( $column, array( 'option_name', 'meta_key' ), true ) ) {
				continue;
			}
			$seen[ $table ] = true;
			self::assertSame( substr_count( $live, $url ) + substr_count( $live, rtrim( $folder, '/' ) ), substr_count( $copy, "$url/staging" ) + substr_count( $copy, "{$folder}staging" ), $live );
			if ( false === strpos( $live, $folder ) && 1 !== preg_match( '/O:\d+:"/', $live ) ) {
				self::assertSame( $form( $live ), $form( $copy ), $live );
			}
		}
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options ) as $table ) {
			self::assertArrayHasKey( $table, $seen );
		}
		$object = unserialize( (string) self::one( "SELECT option_value FROM abs1_options WHERE option_name = 'it_object'" ), array( 'allowed_classes' => array( 'stdClass' ) ) );
		self::assertSame( array( 'url' => "$url/staging/ü", 'dir' => "{$folder}staging/wp-content/cache/" ), (array) $object );
	}

	public function testItsAccountsLogInToTheCopyWithTheirRights(): void {
		global $wpdb;
		self::at_rows();
		self::copied();
		foreach ( array( 'siteurl', 'home' ) as $name ) {
			self::assertSame( self::address() . '/staging', self::one( "SELECT option_value FROM abs1_options WHERE option_name = '$name'" ) );
		}
		self::assertNull( self::one( "SELECT option_id FROM abs1_options WHERE option_name = '{$wpdb->prefix}user_roles'" ) );
		self::assertNull( self::one( "SELECT umeta_id FROM abs1_usermeta WHERE meta_key LIKE '" . $wpdb->esc_like( $wpdb->prefix ) . "%'" ) );
		$admin = AB_MCP_IT_Sites::site( 'a' )['admin'];
		$own   = $wpdb->prefix;
		try {
			$wpdb->set_prefix( 'abs1_' );
			wp_cache_flush();
			wp_roles()->for_site();
			$user = wp_authenticate_username_password( null, $admin['login'], $admin['password'] );
			self::assertInstanceOf( WP_User::class, $user );
			self::assertSame( array( 'abs1_capabilities', array( 'administrator' ), true ), array( $user->cap_key, $user->roles, $user->has_cap( 'manage_options' ) ) );
		} finally {
			$wpdb->set_prefix( $own );
			wp_cache_flush();
			wp_roles()->for_site();
		}
	}

	public function testAValueThatWouldBeLongerThanItsColumnStaysAsItIs(): void {
		$url   = self::address();
		$table = $this->own( 'it_short', '( id INT NOT NULL PRIMARY KEY, a VARCHAR(' . ( strlen( $url ) + 10 ) . ') CHARACTER SET utf8mb4, b TINYTEXT CHARACTER SET utf8mb4 )' );
		self::sql( "INSERT INTO `$table` VALUES ( 1, '$url/ü', CONCAT( '$url/', REPEAT( 'ü', 100 ) ) ), ( 2, '$url/üü', CONCAT( '$url/', REPEAT( 'ü', 113 ) ) )" );
		self::at_rows();
		$figures = self::copied();
		self::assertSame( array( 'count' => 2, 'table' => $table ), $figures['kept'] );
		self::assertSame(
			array( array( "$url/staging/ü", "$url/staging/" . str_repeat( 'ü', 100 ) ), array( "$url/üü", "$url/" . str_repeat( 'ü', 113 ) ) ),
			$GLOBALS['wpdb']->get_results( 'SELECT a, b FROM abs1_it_short ORDER BY id', ARRAY_N )
		);
		self::assertCount( 2, array_filter( self::assert_same(), static fn( array $one ): bool => $table === $one[0] ) );
	}

	/** Two addresses that differ only behind the beginning a unique key has of them are two rows in the copy too. */
	public function testAnAddressInAUniqueKeyOverItsBeginningMakesNoTwoRowsOne(): void {
		$url   = self::address();
		$long  = $url . '/' . str_repeat( 'x', 184 - strlen( $url ) );
		$table = $this->own( 'it_url', '( id INT NOT NULL PRIMARY KEY, url VARCHAR(500) NOT NULL, UNIQUE KEY (url(191)) )' );
		self::sql( "INSERT INTO `$table` VALUES ( 1, '{$long}aaaaaa' ), ( 2, '{$long}bbbbbb' ), ( 3, '$url/' )" );
		self::at_rows();
		self::assertSame( array( 'count' => 2, 'table' => $table ), self::copied()['kept'] );
		self::assertSame( array( "{$long}aaaaaa", "{$long}bbbbbb", "$url/staging/" ), $GLOBALS['wpdb']->get_col( 'SELECT url FROM abs1_it_url ORDER BY id' ) );
	}

	/** Without a name for it, the address of the copy is that of this site: only the names of rights are its own. */
	public function testWhereTheAddressIsTheSameEveryTableIs(): void {
		global $wpdb;
		self::at_rows();
		self::copied( static fn( array $order, float $until ): array => Rows::run( array( 'name' => '' ) + $order, $until ) );
		foreach ( self::names( $wpdb->prefix ) as $table ) {
			if ( ! in_array( $table, array( $wpdb->options, $wpdb->usermeta ), true ) ) {
				self::assertSame( self::held( $table ), self::held( 'abs1_' . substr( $table, strlen( $wpdb->prefix ) ) ), $table );
			}
		}
		self::assertSame( array( 'option_name', 'meta_key' ), array_values( array_unique( array_column( self::assert_same(), 1 ) ) ) );
	}

	public function testWhereItsRowsNameTwoAddressesByNowItStops(): void {
		global $wpdb;
		self::at_rows();
		$was          = self::one( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'home'" );
		$home         = static fn( string $value ) => $wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => 'home' ) );
		$this->undo[] = static fn() => $home( $was );
		$home( self::address() . '/blog' );
		self::stops( 'two_addresses' );
		$home( $was . '/' );
		self::copied();
		self::assert_same();
	}

	/* ------------------------------------------- over more than one request */

	#[TestWith( array( 'PRIMARY KEY (a,b)', 1 ) )]
	#[TestWith( array( 'PRIMARY KEY (a,b)', 2 ) )]
	#[TestWith( array( 'KEY (a)', 1 ) )]
	#[TestWith( array( 'KEY (a)', 2 ) )]
	public function testAPieceThatWasWrittenAndNotStoredIsThereOnce( string $key, int $window ): void {
		$table = $this->own( 'it_many', "( a INT NOT NULL, b INT NOT NULL, t VARCHAR(60), $key )" );
		self::many( $table, "n DIV 7, n MOD 7, CONCAT( '" . self::address() . "/', n )" );
		$id   = self::at_rows()['id'];
		$dies = static function ( array $order ) use ( $table, $window ): array {
			$said = Rows::run( $order, 0.0 );
			if ( $window * Rows::ROWS === self::rows_of( $said['at'], $table ) ) {
				throw new RuntimeException( 'The request ends here.' );
			}
			return $said;
		};
		self::stops( 'error', $dies );
		self::assertSame( 1 === $window ? null : Rows::ROWS, self::rows_of( Copy::state()['at'], $table ) );
		self::assertSame( (string) ( $window * Rows::ROWS ), $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM abs1_it_many' ) );
		$once = 0;
		$this->filter( 'query', static function ( string $sql ) use ( &$once ): string {
			if ( false !== strpos( $sql, 'CREATE TABLE IF NOT EXISTS `abs1_it_many`' ) && 1 === ++$once ) {
				throw new RuntimeException( 'The request ends between the old table and the new one.' );
			}
			return $sql;
		} );
		if ( 'KEY (a)' === $key ) {
			self::stops( 'error' );
			self::assertNotContains( 'abs1_it_many', self::names( 'abs' ) );
		}
		$figures = self::copied();
		self::assertSame( $id, Copy::state()['id'] );
		self::assertSame( count( self::assert_same() ), $figures['changed'] );
		self::assertSame( (string) self::MANY, self::one( "SELECT COUNT(*) FROM abs1_it_many WHERE t LIKE '" . self::address() . "/staging/%'" ) );
		self::assertGreaterThan( self::MANY, $figures['rows'] );
		self::assertLessThan( 2 * self::MANY, $figures['rows'], 'a table that begins anew is counted once' );
	}

	#[TestWith( array( 'PRIMARY KEY (n)' ) )]
	#[TestWith( array( 'KEY (n)' ) )]
	public function testLiveGoesOnWhileItIsCopied( string $key ): void {
		global $wpdb;
		$table = $this->own( 'it_busy', "( n INT NOT NULL, t VARCHAR(20), $key )" );
		self::many( $table, "n, 'as it was'" );
		self::at_rows();
		$other        = self::another();
		$this->undo[] = static fn() => $other->close();
		$changes      = array( "DELETE FROM `$table` WHERE n BETWEEN 1990 AND 2010", "INSERT INTO `$table` VALUES ( 90000, 'new' )", "UPDATE `$table` SET t = 'changed' WHERE n IN ( 5, 4200 )", "INSERT INTO `$table` VALUES ( -1, 'new' )", "DELETE FROM `$table` WHERE n = 4300" );
		$this->filter( 'query', static function ( string $sql ) use ( $table, $other, &$changes ): string {
			if ( 1 === preg_match( "/^SELECT (?!COUNT).* FROM `$table`/s", $sql ) && array() !== $changes ) {
				$other->query( array_shift( $changes ) ); // phpcs:ignore WordPress.DB -- a statement of this case.
			}
			return $sql;
		} );
		self::copied();
		self::assertSame( array(), $changes );
		$still = "SELECT COUNT(*), COUNT( DISTINCT n ) FROM `%s` WHERE n BETWEEN 100 AND 1900 AND t = 'as it was'";
		self::assertSame( array( '1801', '1801' ), $wpdb->get_row( sprintf( $still, $table ), ARRAY_N ) ); // phpcs:ignore WordPress.DB -- as above.
		self::assertSame( array( '1801', '1801' ), $wpdb->get_row( sprintf( $still, 'abs1_it_busy' ), ARRAY_N ) ); // phpcs:ignore WordPress.DB -- as above.
		self::assertSame( array( 'changed', 'new' ), $wpdb->get_col( 'SELECT t FROM abs1_it_busy WHERE n IN ( 4200, 90000 ) ORDER BY n' ) );
	}

	/** A row that comes between two others after their sizes were read pushes none out. */
	public function testARowThatComesInTheLastWindowPushesNoneOut(): void {
		$table = $this->own( 'it_gap', '( k VARCHAR(20) NOT NULL PRIMARY KEY )' );
		self::sql( "INSERT INTO `$table` VALUES ( 'a' ), ( 'c' )" );
		self::at_rows();
		$other        = self::another();
		$this->undo[] = static fn() => $other->close();
		$read         = 0;
		$this->filter( 'query', static function ( string $sql ) use ( $table, $other, &$read ): string {
			if ( 1 === preg_match( "/^SELECT (?!COUNT).* FROM `$table`/s", $sql ) && 2 === ++$read ) {
				$other->query( "INSERT INTO `$table` VALUES ( 'b' )" ); // phpcs:ignore WordPress.DB -- a statement of this case.
			}
			return $sql;
		} );
		self::copied();
		self::assertSame( array( 'a', 'b', 'c' ), $GLOBALS['wpdb']->get_col( 'SELECT k FROM abs1_it_gap ORDER BY k' ) );
	}

	#[TestWith( array( "ADD COLUMN more VARCHAR(20) NOT NULL DEFAULT 'ü' AFTER a" ) )]
	#[TestWith( array( 'DROP COLUMN t' ) )]
	#[TestWith( array( 'DROP PRIMARY KEY, ADD KEY (a)' ) )]
	public function testATableMadeAnewOnLiveInTheMiddleIsSoInTheCopy( string $change ): void {
		$table = $this->own( 'it_many', '( a INT NOT NULL, t VARCHAR(20), PRIMARY KEY (a) )' );
		self::many( $table, 'n, n' );
		self::at_rows();
		$changed = false;
		$figures = self::copied( self::slowly( static function ( array $at ) use ( $table, $change, &$changed ): void {
			if ( ! $changed && Rows::ROWS === self::rows_of( $at, $table ) ) {
				self::sql( "ALTER TABLE `$table` $change" );
				$changed = true;
			}
		} ) );
		self::assertTrue( $changed );
		self::assert_same();
		self::assertLessThan( 2 * self::MANY, $figures['rows'] );
	}

	public function testATableMadeAnewBeforeItsFirstRowIsSoInTheCopyAndANewOneStaysAway(): void {
		$table = $this->own( 'it_many', '( a INT NOT NULL, PRIMARY KEY (a) )' );
		self::many( $table, 'n', 5 );
		self::at_rows();
		self::sql( "ALTER TABLE `$table` ADD COLUMN t VARCHAR(9) DEFAULT 'ü'" );
		$late = $this->own( 'it_late', '( a INT NOT NULL PRIMARY KEY )' );
		self::many( $late, 'n', 5 );
		self::copied();
		self::assertNotContains( 'abs1_it_late', self::names( 'abs' ) );
		self::sql( "DROP TABLE `$late`" );
		self::assert_same();
	}

	/** Large rows beside many small ones: what a piece holds in memory has nothing to do with the size of the table. */
	public function testAWindowHoldsNoMoreThanItsBytes(): void {
		$table = $this->own( 'it_large', '( n INT NOT NULL PRIMARY KEY, t LONGTEXT )' );
		self::many( $table, "n, IF( n > 1000 AND n < 1025, REPEAT( 'ü', 1500000 ), REPEAT( 'b', n MOD 50 ) )" );
		self::at_rows();
		$most  = 0;
		$piece = static function ( array $order, float $until ) use ( &$most ): array {
			gc_collect_cycles();
			memory_reset_peak_usage();
			$from = memory_get_usage();
			$said = Rows::run( $order, $until );
			$most = max( $most, memory_get_peak_usage() - $from );
			return $said;
		};
		self::copied( $piece );
		self::assert_same();
		self::assertLessThan( 48 * 1024 * 1024, $most, 'of 72 MB in large rows' );
	}

	/* ---------------------------------------------------- what stops it */

	public function testWhereTheDatabaseRefusesARowTheWholeCopyGoesAtOnce(): void {
		if ( self::is_mysql() ) {
			self::markTestSkipped( 'MySQL has no setting that lets a row in against a rule of its table.' );
		}
		$table = $this->own( 'it_rule', '( n INT NOT NULL PRIMARY KEY, CHECK ( n < 3 ) )' );
		self::sql( 'SET SESSION check_constraint_checks = 0' );
		self::many( $table, 'n', 5 );
		self::sql( 'SET SESSION check_constraint_checks = 1' );
		self::at_rows();
		$before = self::live( 'none' );
		$at     = self::stops( 'write' );
		self::assertSame( array( $table, 4025 ), array( $at['table'], $at['error'] ) );
		self::assertArrayNotHasKey( 'stands', $at );
		self::assertSame( array(), self::names( 'abs' ), 'the badge too' );
		self::assertSame( array_filter( $before, static fn( string $name ): bool => 0 !== strpos( $name, 'abs1_' ), ARRAY_FILTER_USE_KEY ), self::live() );
		self::stops( 'not_ours' );
	}

	public function testWhatDoesNotGoIsSaidAndTheFirstCodeStays(): void {
		global $wpdb;
		self::at_rows();
		$other        = self::another();
		$this->undo[] = static fn() => $other->close();
		$other->query( 'LOCK TABLES abs1_posts WRITE' );
		$at = self::stops( 'write' );
		self::assertSame( array( $wpdb->posts, 1205, 'write' ), array( $at['table'], $at['error'], $at['stands'] ) );
		self::assertContains( 'abs1_' . Db::BADGE, self::names( 'abs' ) );
		// Tables are gone already: the next request goes on with that, never with the rows.
		$other->query( 'UNLOCK TABLES' );
		$at = self::stops( 'write' );
		self::assertSame( array( $wpdb->posts, 1205, false ), array( $at['table'], $at['error'], isset( $at['stands'] ) ) );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	/** The process ends while the copy goes, before the order says so. */
	public function testACopyThatWasGoingIsNeverFilledAgain(): void {
		self::at_rows();
		$this->filter( 'query', static function ( string $sql ): string {
			if ( false !== strpos( $sql, 'DROP TABLE IF EXISTS `abs1_posts`' ) ) {
				throw new RuntimeException( 'The request ends here.' );
			}
			return $sql;
		} );
		self::stops( 'error', static function ( array $order ): array {
			( new Db( $order ) )->drop_all();
			return array();
		} );
		self::assertNotContains( 'abs1_options', self::names( 'abs' ) );
		array_pop( $this->undo )();
		self::stops( 'write' );
		self::assertSame( array(), self::names( 'abs' ) );
	}

	public function testBelowTheReserveTheCopyGoes(): void {
		global $wpdb;
		$disk         = new class() extends AB_MCP_Own_Copy_Disk {
			/** @var int|null */
			public $free = null;

			public function free( $dir ) {
				return $this->free;
			}
		};
		Check::$disk  = $disk;
		$this->undo[] = static function (): void {
			Check::$disk = null;
		};
		$takes = static function ( int $bytes ) use ( $wpdb ): void {
			$order            = Copy::state();
			$order['figures'] = array( 'check' => array( 'bytes' => $bytes, 'tables' => 1000 ) ) + $order['figures'];
			self::assertSame( 1, $wpdb->update( $wpdb->options, array( 'option_value' => wp_json_encode( $order ) ), array( 'option_name' => Copy::OPTION ) ) );
		};
		self::at_rows();
		$takes( 1000 );
		$disk->free = Check::RESERVE_MIN;
		self::assertSame( 'enough', self::go( null, static fn( array $order ): array => array( 'code' => 'enough' ) + Rows::run( $order, 0.0 ) )['code'] );
		$takes( 10 * 1024 ** 3 );
		$disk->free = (int) ceil( ( 10 * 1024 ** 3 + 1000 ) * Check::RESERVE ) - 1;
		$before     = self::live();
		self::stops( 'disk' );
		self::assertSame( array(), self::names( 'abs' ) );
		self::assertSame( $before, self::live() );
	}

	public function testARowTooLargeForAPacketIsNamedAndTheCopyGoes(): void {
		$table = $this->own( 'it_large', '( n INT NOT NULL PRIMARY KEY, t LONGTEXT )' );
		self::sql( "INSERT INTO `$table` VALUES ( 1, REPEAT( 'ü', 250000 ) )" );
		$this->server( 'max_allowed_packet', '1048576' );
		$large = $GLOBALS['wpdb'];
		$this->connect_anew();
		self::at_rows();
		self::copied();
		self::assert_same();
		$order = Copy::state();
		foreach ( array( 525000, 2000000 ) as $bytes ) {
			self::tearDownCopy();
			self::assertSame( 1, $large->query( "UPDATE `$table` SET t = REPEAT( 'a', $bytes )" ) ); // phpcs:ignore WordPress.DB -- as above.
			self::at_rows();
			$at = self::stops( 'row_big' );
			self::assertSame( $table, $at['table'] );
			self::assertEqualsWithDelta( $bytes, $at['size'], 50 );
			self::assertSame( array(), self::names( 'abs' ) );
		}
		self::assertNotSame( $order['id'], Copy::state()['id'] );
	}

	/** The copy and its order away, for another one in the same case. */
	private static function tearDownCopy(): void {
		foreach ( self::names( 'abs' ) as $table ) {
			self::sql( "DROP TABLE `$table`" );
		}
		$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => Copy::OPTION ) );
	}

	public function testOnAConnectionMadeAnewNoRowIsWritten(): void {
		self::at_rows();
		$before = self::live( 'none' );
		$cut    = 1;
		$this->filter( 'query', static function ( string $sql ) use ( &$cut ): string {
			if ( $cut > 0 && 1 === preg_match( '/^PREPARE .*REPLACE INTO/s', $sql ) ) {
				--$cut;
				$GLOBALS['wpdb']->close();
				$GLOBALS['wpdb']->db_connect( false );
			}
			return $sql;
		} );
		self::assertSame( 'lost', self::go( null, array( Rows::class, 'run' ) )['code'] );
		self::assertSame( 0, $cut );
		self::assertSame( $before, self::live( 'none' ) );
		self::copied();
		self::assert_same();
	}

	public function testWithoutItsBadgeNoRowIsWritten(): void {
		self::at_rows();
		self::sql( 'DROP TABLE abs1_' . Db::BADGE );
		$before = self::live( 'none' );
		self::stops( 'not_ours' );
		self::assertSame( $before, self::live( 'none' ) );
	}

	public function testATableThatDoesNotReadStopsTheOrderAndTheNextRequestGoesOn(): void {
		global $wpdb;
		self::at_rows();
		$fails = true;
		$this->filter( 'query', static function ( string $sql ) use ( $wpdb, &$fails ): string {
			return $fails && 1 === preg_match( "/^SELECT .* FROM `{$wpdb->posts}`/s", $sql ) ? 'This is no statement' : $sql;
		} );
		self::assertSame( $wpdb->posts, self::stops( 'unread' )['table'] );
		self::assertContains( 'abs1_posts', self::names( 'abs' ) );
		$fails = false;
		self::copied();
		self::assert_same();
	}
}
