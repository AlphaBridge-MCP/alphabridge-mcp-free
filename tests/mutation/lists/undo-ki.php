<?php
/**
 * The clauses of the comparison wp_undo makes before it writes: changed
 * since stays, as before is done, left alone by the change stays, a point
 * without the state after asks first, an undo that did not finish is
 * continued. Held by the unit suite.
 *
 * @package AlphaBridge_MCP
 */

$unit = array( 'vendor/bin/phpunit', '--no-progress', '--filter', 'UndoCompareTest' );

return array(
	array(
		'id'      => 'undo-ki/changed-since',
		'clause'  => 'judge(): what was changed since is not written without force',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => "\t\tif ( array() === \$changed || ! empty( \$opts['force'] ) ) {\n",
		'replace' => "\t\tif ( true ) {\n",
		'run'     => $unit,
		'expect'  => '/testATextWorkedOnSinceIsNotOverwritten/',
	),
	array(
		'id'      => 'undo-ki/before-is-done',
		'clause'  => 'judge(): what is already as before is not written',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => "\t\t\t\tif ( \$again ) {\n",
		'replace' => "\t\t\t\tif ( true ) {\n",
		'run'     => $unit,
		'expect'  => '/testAPostAlreadyAsBeforeIsDoneWithoutAWrite/',
	),
	array(
		'id'      => 'undo-ki/left-alone',
		'clause'  => 'judge(): what the change left alone keeps what it holds now',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => "\t\t\tif ( \$then === \$was ) {\n",
		'replace' => "\t\t\tif ( false ) {\n",
		'run'     => $unit,
		'expect'  => '/testAFieldTheChangeLeftAloneKeepsWhatItHoldsNow/',
	),
	array(
		'id'      => 'undo-ki/not-compared',
		'clause'  => 'judge(): a point without the state after asks first',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => "\t\t} elseif ( ! \$again ) {\n",
		'replace' => "\t\t} elseif ( false ) {\n",
		'run'     => $unit,
		'expect'  => '/testAPointWithoutTheStateAfterAsksFirst/',
	),
	array(
		'id'      => 'undo-ki/midway',
		'clause'  => 'judge(): a step of an undo that died is no change of somebody else',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => ' && ! ( $again && in_array( $loc, $midway, true ) )',
		'replace' => ' && true',
		'run'     => $unit,
		'expect'  => '/testAnUndoThatDiedOnTheWayIsContinuedWithoutForce/',
	),
	array(
		'id'      => 'undo-ki/second-look',
		'clause'  => 'restore_post_fields(): the row is compared once more right before the write',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => "\t\tif ( '' === \$why && isset( \$item['seen'] ) &&",
		'replace' => "\t\tif ( false &&",
		'run'     => $unit,
		'expect'  => '/testAChangeBetweenThePlanAndTheWriteIsNotOverwritten/',
	),
	array(
		'id'      => 'undo-ki/rest-compares',
		'clause'  => 'remaining(): the rest keeps the state the change left',
		'file'    => 'includes/undo/class-undo-restore.php',
		'search'  => 'isset( $entry[\'after\'] ) ? array( \'after\' => $entry[\'after\'] ) : array();',
		'replace' => 'array();',
		'run'     => $unit,
		'expect'  => '/testOfTenPagesSetToDraftTheOneInTheTrashStaysThere/',
	),
	array(
		'id'      => 'undo-ki/undated',
		'clause'  => 'field_state(): the date of an undated draft is no change',
		'file'    => 'includes/undo/class-undo.php',
		'search'  => "\t\tif ( isset( \$fields['post_date'], \$fields['post_date_gmt'] ) &&",
		'replace' => "\t\tif ( false &&",
		'run'     => $unit,
		'expect'  => '/testTheDateOfAnUndatedDraftIsNoChange/',
	),
	array(
		'id'      => 'undo-ki/halfway',
		'clause'  => 'wp_undo: an undo that failed on the way is continued',
		'file'    => 'includes/tools/class-tools-undo-core.php',
		'search'  => "\t\t\$halfway = ! empty( \$res['failed'] ) && empty( \$res['blocked'] );",
		'replace' => "\t\t\$halfway = false;",
		'run'     => $unit,
		'expect'  => '/testAnUndoThatFailedOnTheWayIsContinuedWithoutForce/',
	),
	array(
		'id'      => 'undo-ki/stored-otherwise',
		'clause'  => 'wp_bulk_update_status: the state compared is the one stored, not the one asked for',
		'file'    => 'includes/tools/class-tools-search-bulk.php',
		'search'  => "\t\t\t\tif ( \$stored !== \$status ) {\n\t\t\t\t\t\$left[",
		'replace' => "\t\t\t\tif ( false ) {\n\t\t\t\t\t\$left[",
		'run'     => $unit,
		'expect'  => '/testAStatusTheSiteStoredOtherwiseIsTheOneCompared/',
	),
	array(
		'id'      => 'undo-ki/ahead-post',
		'clause'  => 'wp_update_post: the point is recorded before the row is written',
		'file'    => 'includes/tools/class-tools-content.php',
		'search'  => "\t\t\tif ( ! empty( \$before ) && \$kept ) {",
		'replace' => "\t\t\tif ( false ) {",
		'run'     => $unit,
		'expect'  => '/testThePointIsThereBeforeThePostIsWritten/',
	),
	array(
		'id'      => 'undo-ki/ahead-bulk',
		'clause'  => 'wp_bulk_update_status: the point is recorded before the first change',
		'file'    => 'includes/tools/class-tools-search-bulk.php',
		'search'  => "\t\t\$ahead = array() === \$ahead ? null :",
		'replace' => "\t\t\$ahead = true ? null :",
		'run'     => $unit,
		'expect'  => '/testThePointIsThereBeforeThePostIsWritten/',
	),
	array(
		'id'      => 'undo-ki/running-stays',
		'clause'  => 'select_live(): a point that is being restored is not pushed out',
		'file'    => 'includes/undo/class-undo.php',
		'search'  => "\t\t\tif ( \$held( \$e ) ) {\n",
		'replace' => "\t\t\tif ( false ) {\n",
		'run'     => $unit,
		'expect'  => '/testARunningUndoIsNotPushedOutByNewPoints/',
	),
	array(
		'id'      => 'undo-ki/unread-builder',
		'clause'  => 'AB_MCP_Undo_Builder::record(): a field that did not read gives no point',
		'file'    => 'includes/undo/class-undo-builder.php',
		'search'  => "\t\tif ( array() !== array_column( \$items, 'unread' ) ) {\n",
		'replace' => "\t\tif ( false ) {\n",
		'run'     => $unit,
		'expect'  => '/testABuilderFieldThatDoesNotReadIsNotKeptAsMissing/',
	),
	array(
		'id'      => 'undo-ki/half-the-time',
		'clause'  => 'wp_bulk_update_status: at most half of what PHP allows a request',
		'file'    => 'includes/tools/class-tools-search-bulk.php',
		'search'  => "\t\treturn \$max > 0 ?",
		'replace' => "\t\treturn false ?",
		'run'     => $unit,
		'expect'  => '/testTheBulkChangeStopsAtHalfOfWhatPhpAllows/',
	),
);
