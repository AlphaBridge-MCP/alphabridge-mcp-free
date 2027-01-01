<?php
/**
 * The clauses of the rule for posts that are code (AB_MCP_Code_Posts): the
 * right is refused, the save and the other writes are stopped, a snippet tool
 * is let through, and the option WPCode runs its snippets from is protected.
 *
 * @package AlphaBridge_MCP
 */

// The test the entry expects, alone, as in integration.php.
$one = static fn( $test ) => array( 'vendor/bin/phpunit', '--no-progress', '-c', 'tests/integration/phpunit.xml.dist', '--filter', '/[^A-Za-z0-9_]CodePostsTest::' . $test . '/' );

return array(
	array(
		'id'      => 'code-posts/right',
		'clause'  => 'refuse_right(): a content tool has no right to a snippet',
		'file'    => 'includes/class-code-posts.php',
		'search'  => "\t\treturn array( 'do_not_allow' );\n",
		'replace' => "\t\treturn \$caps;\n",
		'run'     => $one( 'testTheStatusOfManyPostsLeavesTheSnippetAmongThem' ),
		'expect'  => '/testTheStatusOfManyPostsLeavesTheSnippetAmongThem/',
	),
	array(
		'id'      => 'code-posts/save',
		'clause'  => 'refuse_save(): a post is not saved into or out of a code type',
		'file'    => 'includes/class-code-posts.php',
		'search'  => "\t\treturn self::stop( \$type, \$id ) ? true : \$empty;\n",
		'replace' => "\t\treturn \$empty;\n",
		'run'     => $one( 'testAToolOfALaterVersionFindsASnippetClosed' ),
		'expect'  => '/testAToolOfALaterVersionFindsASnippetClosed/',
	),
	array(
		'id'      => 'code-posts/write',
		'clause'  => 'refuse_write(): trash, deletion and fields of a snippet are stopped',
		'file'    => 'includes/class-code-posts.php',
		'search'  => "is_object( \$post ) ? \$post->ID : \$post ) ? false : \$answer;\n",
		'replace' => "is_object( \$post ) ? \$post->ID : \$post ) ? \$answer : \$answer;\n",
		'run'     => $one( 'testAToolOfALaterVersionFindsASnippetClosed' ),
		'expect'  => '/testAToolOfALaterVersionFindsASnippetClosed/',
	),
	array(
		'id'      => 'code-posts/snippet-tools',
		'clause'  => 'watches(): the snippet tools write a snippet',
		'file'    => 'includes/class-code-posts.php',
		'search'  => "\t\t\t|| in_array( \$name, self::SNIPPET_TOOLS, true )\n",
		'replace' => "\t\t\t|| false\n",
		'run'     => $one( 'testTheSnippetToolsAndTheOnesThatSwitchPluginsWriteASnippet' ),
		'expect'  => '/testTheSnippetToolsAndTheOnesThatSwitchPluginsWriteASnippet/',
	),
	array(
		'id'      => 'code-posts/option',
		'clause'  => 'blocklist_groups(): the option WPCode runs its snippets from is protected',
		'file'    => 'includes/class-option-guard.php',
		'search'  => "\t\t\t'wpcode_snippets'              => 'code',\n",
		'replace' => "\t\t\t'wpcode_other'                 => 'code',\n",
		'run'     => $one( 'testTheOptionWPCodeRunsSnippetsFromIsLeftAsItIs' ),
		'expect'  => '/testTheOptionWPCodeRunsSnippetsFromIsLeftAsItIs/',
	),
);
