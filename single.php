<?php
/**
 * Single Post Template
 *
 * Generic template for single posts (standard blog posts).
 * Custom post types use their own templates (single-simulation.php, etc.).
 *
 * @package Infinity
 * @since 1.0.0
 */

get_header();
infinity_the_reading_progress();
?>

<article id="post-<?php the_ID(); ?>" <?php post_class('single-post'); ?>>
    <?php
    while (have_posts()) :
        the_post();
    ?>
        <header class="entry-header container">
            <div class="entry-meta-top">
                <?php
                $categories = get_the_category();
                if ($categories) :
                ?>
                    <span class="post-categories">
                        <?php
                        $cat_links = array();
                        foreach ($categories as $category) {
                            $cat_links[] = '<a href="' . esc_url(get_category_link($category->term_id)) . '">' . esc_html($category->name) . '</a>';
                        }
                        echo implode(', ', $cat_links);
                        ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php the_title('<h1 class="entry-title">', '</h1>'); ?>

            <div class="entry-meta">
                <div class="meta-author">
                    <?php echo get_avatar(get_the_author_meta('ID'), 40); ?>
                    <div class="meta-author-info">
                        <span class="author-name"><?php the_author(); ?></span>
                        <time datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                            <?php echo esc_html(get_the_date()); ?>
                        </time>
                    </div>
                </div>
            </div>
        </header>

        <?php
        // Header video, YouTube, animated GIF or featured image
        // (inc/post-media.php)
        infinity_the_post_header_media();
        ?>

        <?php
        // Render the body first: the content filter collects the
        // headings the table of contents lists (inc/reading-tools.php).
        ob_start();
        the_content();
        $infinity_content = ob_get_clean();

        $infinity_sidebar = infinity_sidebar_layout('post');
        ?>
        <div class="<?php echo esc_attr(infinity_entry_layout_classes($infinity_sidebar)); ?> container">
            <div class="entry-content">
                <?php
                infinity_the_toc('inline');

                echo $infinity_content; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered post content

                wp_link_pages(array(
                    'before' => '<div class="page-links">' . esc_html__('Pages:', 'infinity'),
                    'after'  => '</div>',
                ));
                ?>
            </div>
            <?php
            if ($infinity_sidebar) {
                get_sidebar(null, array('area' => $infinity_sidebar['area']));
            }
            ?>
        </div>

        <footer class="entry-footer container">
            <?php
            $tags = get_the_tags();
            if ($tags) :
            ?>
                <div class="post-tags">
                    <span class="tags-label"><?php esc_html_e('Tags:', 'infinity'); ?></span>
                    <?php
                    foreach ($tags as $tag) {
                        echo '<a href="' . esc_url(get_tag_link($tag->term_id)) . '" class="tag-link">' . esc_html($tag->name) . '</a>';
                    }
                    ?>
                </div>
            <?php endif; ?>

            <?php
            // Post navigation
            the_post_navigation(array(
                'prev_text' => '<span class="nav-subtitle">' . esc_html__('Previous:', 'infinity') . '</span> <span class="nav-title">%title</span>',
                'next_text' => '<span class="nav-subtitle">' . esc_html__('Next:', 'infinity') . '</span> <span class="nav-title">%title</span>',
            ));
            ?>

            <?php if (get_edit_post_link()) : ?>
                <?php
                edit_post_link(
                    sprintf(
                        wp_kses(
                            /* translators: %s: post title */
                            __('Edit <span class="sr-only">%s</span>', 'infinity'),
                            array('span' => array('class' => array()))
                        ),
                        get_the_title()
                    ),
                    '<span class="edit-link">',
                    '</span>'
                );
                ?>
            <?php endif; ?>
        </footer>
    <?php endwhile; ?>
</article>

<?php
/*
 * After the article: ONE next read, then the subscribe form, then
 * comments. The next read shares the post's primary topic (one topic
 * per post, inc/topics.php), else any shared category.
 */
$infinity_next_args = array(
    'post__not_in'        => array(get_the_ID()),
    'posts_per_page'      => 1,
    'ignore_sticky_posts' => true,
    'no_found_rows'       => true,
);
$infinity_next_topic = function_exists('infinity_post_topic') ? infinity_post_topic() : '';
if ($infinity_next_topic) {
    $infinity_next_args = array_merge($infinity_next_args, infinity_topic_query_args($infinity_next_topic));
} else {
    $infinity_next_args['category__in'] = wp_get_post_categories(get_the_ID());
}
$infinity_next = !empty($infinity_next_args['category__in']) ? new WP_Query($infinity_next_args) : null;
if ($infinity_next && $infinity_next->have_posts()) :
    $infinity_next->the_post();
?>
<section class="read-next container" aria-labelledby="related-heading">
    <h2 id="related-heading" class="read-next-label"><?php esc_html_e('Read next', 'infinity'); ?></h2>
    <a class="read-next-link" href="<?php the_permalink(); ?>">
        <span class="read-next-title"><?php the_title(); ?></span>
        <span class="read-next-meta"><?php echo esc_html(sprintf(_n('%s min read', '%s min read', infinity_reading_minutes(get_post()), 'infinity'), number_format_i18n(infinity_reading_minutes(get_post())))); ?> &rarr;</span>
    </a>
</section>
<?php
    wp_reset_postdata();
endif;

// Subscribe sits above the comments; footer.php then skips its copy
if (function_exists('infinity_subscribe_band')) {
    infinity_subscribe_band('article-end');
}

if (comments_open() || get_comments_number()) {
    comments_template();
}

get_footer();
