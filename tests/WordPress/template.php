<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head><?php wp_head(); ?></head>
<body>
<?php
// The test sites have no theme. This does what any theme does.
printf( '<p>%d found on %d pages</p>', $GLOBALS['wp_query']->found_posts, $GLOBALS['wp_query']->max_num_pages );

while ( have_posts() ) {
	the_post();
	the_title( '<h2>', '</h2>' );
	the_content();
}

wp_footer();
?>
</body>
</html>
