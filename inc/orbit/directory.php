<?php
namespace Infinity\Orbit;
defined('ABSPATH') || exit;
$entries = archive();
$groups = [];
foreach ($entries as $entry) {
    $groups[$entry[3][0]][] = $entry;
}
ksort($groups);
start_page();
?>
<main class="measure">
    <nav>
        <a href="<?php echo esc_url(home_url('/')); ?>"><img width="40" height="40" src="<?php echo esc_url(INFINITY_URI . ASSETS . 'art/sign.png'); ?>" alt="">Elliot Telford</a>
        <a href="<?php echo esc_url(home_url('/#find')); ?>">Search posts</a>
    </nav>
    <h1 id="topics">Writing by topic</h1>
    <p><?php echo count($entries); ?> posts. Newest first in each topic.</p>
    <div class="contents">
        <?php foreach ($groups as $topic => $posts) : ?>
            <a href="#<?php echo esc_attr(sanitize_title($topic)); ?>"><?php echo esc_html($topic); ?> <small><?php echo count($posts); ?></small></a>
        <?php endforeach; ?>
    </div>
    <?php foreach ($groups as $topic => $posts) : ?>
        <section id="<?php echo esc_attr(sanitize_title($topic)); ?>">
            <div><h2><?php echo esc_html($topic); ?></h2><a href="#topics">All topics</a></div>
            <ul>
                <?php foreach ($posts as [$url, $label, $date]) : ?>
                    <li><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?>
                        <time datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html(substr($date, 0, 4)); ?></time>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
