<?php
namespace Infinity\Orbit;
defined('ABSPATH') || exit;
$art = INFINITY_URI . ASSETS . 'art/';
$entries = archive();
$cards = picks();
$primary = count(array_filter($cards, static fn($card) => !$card['extra']));
start_page();
?>
    <svg
      width="0"
      height="0"
      style="position: absolute; width: 0; height: 0"
      aria-hidden="true"
    >
      <defs>
        <symbol id="arr" viewBox="0 0 24 24">
          <path d="M4 12h16m-7-7 7 7-7 7" />
        </symbol>
        <symbol id="out" viewBox="0 0 24 24">
          <path d="M5 19 19 5M6 5h13v13" />
        </symbol>
        <symbol id="target" viewBox="0 0 24 24">
          <path d="M12 1v5m0 12v5M1 12h5m12 0h5" />
          <circle cx="12" cy="12" r="8" />
          <circle cx="12" cy="12" r="1" />
        </symbol>
        <symbol id="spin" viewBox="0 0 24 24">
          <path
            d="M4 9a9 9 0 0 1 16-2l1 2m0-5v5h-5M20 15a9 9 0 0 1-16 2l-1-2m0 5v-5h5"
          />
        </symbol>
      </defs>
    </svg>
    <main>
      <section
        tabindex="-1"
        id="universe"
        data-world="game" data-art="<?php echo esc_url($art); ?>"
        aria-label="Elliot Telford’s work"
        aria-roledescription="gallery"
      >
        <canvas
          id="clouds"
          aria-hidden="true"
          style="
            position: absolute;
            width: 100%;
            height: 100%;
            opacity: 0.9;
            pointer-events: none;
          "
        ></canvas>
        <canvas id="stars" aria-hidden="true"></canvas>
        <header>
          <a href="#game" aria-label="Elliot Telford home" id="home"
            ><img src="<?php echo esc_url($art); ?>sign.png" alt="" />
            <h1 style="font: inherit">Elliot Telford</h1></a
          >
          <nav aria-label="More from Elliot">
            <a href="#writing">Writing</a
            ><a href="<?php echo esc_url(home_url('/elliot/')); ?>">About</a>
            <div class="tools">
              <button
                id="motion"
                aria-label="Pause motion"
                title="Pause motion"
                class="tool"
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M8 5v14m8-14v14" stroke-width="2.5" />
                </svg>
              </button>
              <button
                id="expand"
                aria-label="Full screen"
                title="Full screen"
                class="tool"
                hidden
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6" />
                </svg>
              </button>
            </div>
          </nav>
        </header>
        <section
          id="game" data-orbit-project="etu"
          class="scene game current"
          aria-label="Explore the Universe 2175"
        >
          <div class="closeup" id="chase">
            <img
              alt="Megabot pursuing a fighter through an asteroid belt"
              src="<?php echo esc_url($art); ?>boss.webp"
              fetchpriority="low"
            />
          </div>
          <div class="stage">
            <div class="story">
              <h2 aria-label="Explore the Universe 2175">
                <img src="<?php echo esc_url($art); ?>explore.webp" alt="Explore" /><span class="the"
                  >THE</span
                ><img src="<?php echo esc_url($art); ?>universe.webp" alt="Universe" /><img
                  src="<?php echo esc_url($art); ?>2175.webp"
                  alt="2175"
                />
              </h2>
              <a
                class="etu-demo header-cta" data-cta="demo" data-project="etu" data-placement="homepage_hero"
                href="https://www.exploretheuniverse2175.com/demo"
                aria-label="Try the Demo — Explore the Universe 2175"
              >
                <span class="etu-demo-plate">
                  <img
                    class="etu-demo-emblem"
                    src="<?php echo esc_url($art); ?>etu-type.webp"
                    alt=""
                    width="480"
                    height="200"
                  />
                  <span class="etu-demo-copy">
                    <span class="etu-type">
                      <span class="etu-type-depth" aria-hidden="true"
                        >Try the Demo</span
                      >
                      <span class="etu-type-face">Try the Demo</span>
                    </span>
                    <span class="etu-demo-sub">Explore the Universe 2175</span>
                  </span>
                  <span class="etu-demo-sparks" aria-hidden="true"></span>
                </span>
              </a>
            </div>
            <div class="world mecha">
              <div class="body">
                <img
                  alt="Mechatropolis, a machine planet with one glowing red eye"
                  src="<?php echo esc_url($art); ?>mecha.webp"
                  fetchpriority="high"
                />
              </div>
              <span id="laser"></span
              ><button
                class="eye"
                tabindex="-1"
                aria-label="Activate Megabot’s eye"
              ></button>
              <button
                class="spot"
                id="wake"
                aria-controls="chase"
                aria-expanded="false"
              >
                <svg aria-hidden="true"><use href="#target" /></svg
                ><b>Awaken Megabot</b>
              </button>
            </div>
          </div>
        </section>
        <section id="physics" data-orbit-project="parkers" class="scene" aria-label="Parker’s Physics" inert>
          <div class="stage">
            <div class="story">
              <div class="kicker">Interactive simulations</div>
              <h2>Parker’s <br />Physics</h2>
              <p>Spin the Earth from daylight into darkness.</p>
              <a class="invite" href="https://parkersphysics.com/earth.html"
                >Open EarthView <svg aria-hidden="true"><use href="#out" /></svg
              ></a>
            </div>
            <div class="world globe">
              <canvas
                id="earth"
                role="img"
                aria-label="Rotating Earth, illustrated with day and night textures. Drag horizontally to spin."
                width="700"
                height="700"
              ></canvas
              ><button class="spot" id="rotate">
                <svg aria-hidden="true"><use href="#spin" /></svg
                ><b>Turn the Earth</b>
              </button>
            </div>
          </div>
        </section>
        <section id="music" class="scene" aria-label="Music by The E.T." inert>
          <div class="stage">
            <div class="story">
              <div class="kicker">Electronic music</div>
              <h2>The E.T.</h2>
              <p id="release">Echoes of Lumari</p>
              <a
                class="invite"
                href="https://open.spotify.com/artist/656cOBMdQmS3QIySIgiNc6"
                >Listen on Spotify
                <svg aria-hidden="true"><use href="#out" /></svg
              ></a>
            </div>
            <div class="world sound">
              <button class="cover" aria-label="Show next cover">
                <img
                  id="album"
                  src="<?php echo esc_url($art); ?>echoes.webp"
                  fetchpriority="low"
                  alt="Echoes of Lumari cover"
                />
              </button>
              <button class="spot" id="coverNext">
                <svg aria-hidden="true"><use href="#arr" /></svg
                ><b>Next cover</b>
              </button>
            </div>
          </div>
        </section>
        <section
          id="land" data-orbit-project="landscaping"
          class="scene gardens"
          aria-label="Telford Landscaping"
          inert
        >
          <div class="land">
            <img
              src="<?php echo esc_url($art); ?>deck.webp"
              fetchpriority="low"
              id="photo"
              alt="Redwood deck at a cabin beneath tall trees"
            />
          </div>
          <div class="stage">
            <div class="story">
              <div class="kicker">Sierra foothills</div>
              <h2>Telford <br />Landscaping</h2>
              <a
                class="invite"
                href="https://www.telfordlandscaping.com/portfolio"
                >View my work <svg aria-hidden="true"><use href="#out" /></svg
              ></a>
            </div>
            <div class="world">
              <button class="spot" id="photoNext">
                <svg aria-hidden="true"><use href="#arr" /></svg
                ><b>Next photo</b>
              </button>
            </div>
          </div>
        </section>
        <section id="yoga" class="scene" aria-label="Yoga with Elliot" inert>
          <div class="stage">
            <div class="story">
              <div class="kicker">Practice with Elliot</div>
              <h2>Yoga</h2>
              <p>
                Follow the circle for a breath, or explore the class archive.
              </p>
              <a class="invite" href="<?php echo esc_url(home_url('/yoga/')); ?>"
                >Explore yoga <svg aria-hidden="true"><use href="#out" /></svg
              ></a>
            </div>
            <div class="world breath">
              <button class="aura" aria-label="Start breathing guide">
                <span>Breathe</span>
              </button>
              <button class="spot" id="breathe">
                <svg aria-hidden="true"><use href="#target" /></svg
                ><b>Start breathing</b>
              </button>
            </div>
          </div>
        </section>
        <nav class="rail" aria-label="Choose a project">
          <svg aria-hidden="true"><path id="orbit" /></svg>
          <button
            class="step"
            id="prev"
            aria-label="Previous project"
            aria-keyshortcuts="ArrowLeft"
          >
            <svg aria-hidden="true"><use href="#arr" /></svg>
          </button>
          <div class="track">
            <button aria-controls="game" aria-current="true">
              <span class="planet"></span><strong>Game</strong>
            </button>
            <button aria-controls="physics">
              <span class="planet"></span><strong>Physics</strong>
            </button>
            <button aria-controls="music">
              <span class="planet"><i></i></span><strong>Music</strong>
            </button>
            <button aria-controls="land">
              <span class="planet"></span><strong>Landscaping</strong>
            </button>
            <button aria-controls="yoga">
              <span class="planet"></span><strong>Yoga</strong>
            </button>
          </div>
          <button
            class="step"
            id="next"
            aria-label="Next project"
            aria-keyshortcuts="ArrowRight"
          >
            <svg aria-hidden="true"><use href="#arr" /></svg>
          </button>
        </nav>
        <div class="sr" id="status" aria-live="polite" aria-atomic="true"></div>
        <noscript
          ><style>
            .continue,
            .rail,
            .spot,
            .eye,
            .tools {
              display: none;
            }
          </style>
          <div
            style="
              position: absolute;
              bottom: 0;
              background: #05080f;
              padding: 1em;
              z-index: 20;
              width: 100%;
              display: flex;
              flex-wrap: wrap;
              justify-content: space-around;
              gap: 1em;
            "
          >
            <a href="https://parkersphysics.com/">Physics</a
            ><a href="<?php echo esc_url(home_url('/music/')); ?>">Music</a
            ><a href="https://www.telfordlandscaping.com/">Landscaping</a
            ><a href="<?php echo esc_url(home_url('/yoga/')); ?>">Yoga</a>
          </div></noscript
        >

        <a class="continue" href="#writing" aria-label="Explore writing"
          ><span>Explore writing</span
          ><svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="m5 9 7 7 7-7" /></svg
        ></a>
      </section>
      <section
        id="writing"
        class="journal"
        aria-labelledby="writing-title"
        tabindex="-1"
      >
        <div class="measure">
          <div class="journal-head intro">
            <h2 id="writing-title">Start here</h2>
            <div class="shortcuts">
              <a class="small-link" id="skip-latest" href="#archive"
                ><span>Latest<span> posts</span></span>
                <svg aria-hidden="true"><use href="#arr" /></svg
              ></a>
              <a class="small-link" href="#find" hidden id="find-link"
                ><svg viewBox="0 0 24 24" aria-hidden="true">
                  <circle cx="10" cy="10" r="6.8" />
                  <path d="m15 15 6 6" /></svg
                >Search<span> all <?php echo count($entries); ?> posts</span></a
              >
            </div>
          </div>
          <div
            class="paths"
            role="group"
            aria-label="Choose a reading topic"
            hidden
          >
            <button
              type="button"
              data-read=""
              aria-controls="picks"
              aria-pressed="true"
            >
              <?php echo $primary; ?> picks</button
            ><button
              type="button"
              data-read="Game dev"
              aria-controls="picks"
              aria-pressed="false"
            >
              Game dev</button
            ><button
              type="button"
              data-read="Physics"
              aria-controls="picks"
              aria-pressed="false"
            >
              Physics</button
            ><button
              type="button"
              data-read="Yoga"
              aria-controls="picks"
              aria-pressed="false"
            >
              Yoga</button
            ><button
              type="button"
              data-read="Anatomy"
              aria-controls="picks"
              aria-pressed="false"
            >
              Anatomy</button
            ><button
              type="button"
              data-read="Philosophy"
              aria-controls="picks"
              aria-pressed="false"
            >
              Philosophy</button
            ><button
              type="button"
              data-read="Music"
              aria-controls="picks"
              aria-pressed="false"
            >
              Music</button
            ><button
              type="button"
              data-read="Outdoors"
              aria-controls="picks"
              aria-pressed="false"
            >
              Outdoors
            </button>
          </div>
          <span class="sr" role="status" id="path-status"></span>
          <ul class="picks" id="picks">
            <?php foreach ($cards as $slug => $card) :
                $id = 'story-' . $entries[$slug][5];
                ?>
                <li data-read="<?php echo esc_attr($card['topic']); ?>" <?php if ($card['extra']) echo 'data-extra hidden'; ?>>
                    <a href="<?php echo esc_url($entries[$slug][0]); ?>" aria-labelledby="<?php echo esc_attr($id); ?>" aria-describedby="<?php echo esc_attr($id . '-info'); ?>">
                        <div class="pick-art">
                            <img loading="lazy" decoding="async" alt="" src="<?php echo esc_url($art . $card['img']); ?>"
                                 width="<?php echo (int) $card['width']; ?>" height="<?php echo (int) $card['height']; ?>">
                        </div>
                        <div class="pick-copy">
                            <div class="pick-info" id="<?php echo esc_attr($id . '-info'); ?>">
                                <span><?php echo esc_html($card['topic']); ?></span><span><?php echo esc_html($card['time']); ?></span>
                            </div>
                            <h3 id="<?php echo esc_attr($id); ?>"><?php echo esc_html($card['title']); ?></h3>
                            <p><?php echo esc_html($card['summary']); ?></p>
                            <span class="read" aria-hidden="true"><?php echo esc_html($card['label']); ?></span>
                        </div>
                    </a>
                </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </section>
      <section
        class="journal"
        id="archive"
        tabindex="-1"
        aria-labelledby="archive-title"
      >
        <div class="measure archive">
          <div class="journal-head">
            <h2 id="archive-title">Writing archive</h2>
            <a class="small-link" href="<?php echo esc_url(home_url('/writing/')); ?>">Browse by topic</a>
          </div>
          <div role="search" class="lookup" hidden>
            <label class="searchbox"
              ><svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="10" cy="10" r="6.8" />
                <path d="m15 15 6 6" /></svg
              ><input
                type="search"
                id="find"
                aria-label="Search by title or topic"
                placeholder="Search by title or topic"
                autocomplete="off"
                spellcheck="false"
            /></label>
            <label class="filter"
              ><span class="sr">Filter articles by topic</span>
              <select id="topics" aria-controls="articles">
                <option value="">All topics</option>
                <option>Game dev</option>
                <option>Physics</option>
                <option>Music</option>
                <option>Landscaping</option>
                <option>Yoga</option>
                <option>Anatomy</option>
                <option>Travel</option>
                <option>Health</option>
                <option>Philosophy</option>
                <option>Science</option>
                <option>Stories</option>
                <option>Essays</option></select
              ><svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="m6 9 6 6 6-6" /></svg
            ></label>
          </div>
          <div class="matches" hidden>
            <span id="results" role="status" aria-atomic="true"></span>
            <button id="clear" type="button" hidden>Clear filters</button>
          </div>
          <?php
          $latest = reset($entries);
          $is_trailer = 'explore-the-universe-2175-demo-gameplay-roadmap' === array_key_first($entries);
          $poster = $is_trailer ? $art . 'turret.webp' : ($latest ? get_the_post_thumbnail_url($latest[5], 'large') : '');
          if ($latest && $poster) :
              ?>
              <a class="feature" href="<?php echo esc_url($latest[0]); ?>">
                  <div class="feature-art">
                      <img width="1300" height="732" loading="lazy" src="<?php echo esc_url($poster); ?>" alt="">
                  </div>
                  <div class="feature-copy">
                      <div class="metadata">
                          <span class="subject">Latest · <?php echo esc_html($latest[3][0]); ?></span>
                          <time datetime="<?php echo esc_attr($latest[2]); ?>"><?php echo esc_html(get_the_date('M j, Y', $latest[5])); ?></time>
                      </div>
                      <h3><?php echo esc_html($latest[1]); ?></h3>
                      <p><?php echo esc_html($is_trailer ? 'How do you show the chaos of a Megabot attack? A look at space combat, turret defense and the Steam demo.' : wp_trim_words(wp_strip_all_tags(get_post_field('post_excerpt', $latest[5]) ?: strip_shortcodes(get_post_field('post_content', $latest[5]))), 28)); ?></p>
                      <span class="read">Read the article <svg aria-hidden="true"><use href="#arr" /></svg></span>
                  </div>
              </a>
          <?php endif; ?>
          <ul class="articles" id="articles">
              <?php foreach (array_slice($entries, $poster ? 1 : 0, $poster ? 6 : 7) as [$url, $label, $date, $tags]) : ?>
                  <li data-topic="<?php echo esc_attr($tags[0]); ?>">
                      <a href="<?php echo esc_url($url); ?>">
                          <span class="subject"><?php echo esc_html($tags[0]); ?></span>
                          <span class="article-title"><?php echo esc_html($label); ?></span>
                          <time datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html(gmdate('M j, Y', strtotime($date))); ?></time>
                          <svg aria-hidden="true"><use href="#out" /></svg>
                      </a>
                  </li>
              <?php endforeach; ?>
          </ul>
          <template id="orbit-row">
              <li><a><span class="subject"></span><span class="article-title"></span><time></time><svg aria-hidden="true"><use href="#out" /></svg></a></li>
          </template>
          <script type="application/json" id="orbit-index"><?php
              echo wp_json_encode(array_values($entries), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES);
          ?></script>
          <div class="archive-end" hidden>
            <button type="button" id="back" aria-controls="articles">
              <svg aria-hidden="true"><use href="#arr" /></svg>Previous
            </button>
            <span id="pages"></span>
            <button type="button" id="forward" aria-controls="articles">
              Next<svg aria-hidden="true"><use href="#arr" /></svg>
            </button>
          </div>
        </div>
      </section>
    </main>
    <footer>
      <div class="measure">
        <div id="subscribe" class="farewell">
          <h2>New articles in your inbox</h2>
          <a class="small-link" href="<?php echo esc_url(home_url('/sign-up/#subscribe')); ?>"
            >Subscribe <svg aria-hidden="true"><use href="#out" /></svg
          ></a>
        </div>
        <nav aria-label="Footer">
          <a class="to-top" href="#universe"
            ><img width="44" height="44" src="<?php echo esc_url($art); ?>sign.png" alt="" />Back to
            orbit <svg aria-hidden="true"><use href="#arr" /></svg
          ></a>
          <div class="foot-links">
            <a href="<?php echo esc_url(home_url('/projects/')); ?>">Projects</a>
            <a href="<?php echo esc_url(home_url('/music/')); ?>">Music</a>
            <a href="<?php echo esc_url(home_url('/yoga/')); ?>">Yoga</a>
            <a href="<?php echo esc_url(home_url('/elliot/')); ?>">About</a>
            <a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>">Privacy</a>
            <a href="<?php echo esc_url(home_url('/terms-and-conditions/')); ?>">Terms</a>
          </div>
        </nav>
      </div>
    </footer>
    <?php wp_footer(); ?>
  </body>
</html>
