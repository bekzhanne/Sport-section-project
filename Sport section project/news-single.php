<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/news.php';

$slug = $_GET['slug'] ?? '';
$article = is_string($slug) && preg_match('/^[a-z0-9-]{1,120}$/', $slug) ? find_published_news($slug) : null;

// Missing, malformed, or unpublished (draft / scheduled) articles all get the same 404 page.
if (!$article) {
    http_response_code(404);
}

$neighbours = $article ? news_neighbours($article) : ['older' => null, 'newer' => null];
$latest = array_values(array_filter(latest_news(4), static fn (array $item): bool => !$article || $item['slug'] !== $article['slug']));
$latest = array_slice($latest, 0, 3);

$articleLink = static fn (string $slug): string => url('news-single.php?slug=' . rawurlencode($slug));

// Absolute address of this article for the share links.
$shareUrl = '';
if ($article) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $shareUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $articleLink($article['slug']);
}

$pageTitle = ($article ? $article['title'] : 'News not found') . ' · KBTU culturist';
require __DIR__ . '/includes/header.php';
?>
        <main class="news-page">
            <div class="ns-hero-bg">
                <section class="ns-hero">
                    <nav class="breadcrumbs" aria-label="Breadcrumbs">
                        <a href="<?= e(url('mp.php')) ?>">Home</a>
                        <span aria-hidden="true">/</span>
                        <a href="<?= e(url('news.php')) ?>">News</a>
                        <span aria-hidden="true">/</span>
                    </nav>

                    <?php if (!$article): ?>
                        <h1 class="ns-title">News not found</h1>
                        <div class="ns-hero-d"></div>
                        <p class="ns-hero-text">This article does not exist or has not been published yet.</p>
                        <a class="btn btn-outline-white ns-hero-btn" href="<?= e(url('news.php')) ?>">Browse all news</a>
                    <?php else: ?>
                        <h1 class="ns-title"><?= e($article['title']) ?></h1>
                        <div class="ns-hero-d"></div>
                        <div class="marker-date ns-marker-date">
                            <span class="marker">News</span>
                            <time datetime="<?= e(date('Y-m-d', strtotime($article['published_at']))) ?>"><?= e(news_date_long($article['published_at'])) ?></time>
                            <span class="ns-author"><?= e($article['author_name']) ?></span>
                        </div>
                        <?php if ($image = news_image($article['image_path'])): ?>
                            <div class="ns-hero-image">
                                <img src="<?= e(url($image)) ?>" alt="">
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>

            <?php if ($article): ?>
                <article class="ns-article">
                    <section class="ns-content">
                        <?php foreach (news_blocks($article['body']) as $block): ?>
                            <?php if ($block['type'] === 'lead'): ?>
                                <p class="ns-lead"><?= news_inline($block['text']) ?></p>
                            <?php elseif ($block['type'] === 'subtitle'): ?>
                                <h2 class="ns-subtitle"><?= news_inline($block['text']) ?></h2>
                            <?php elseif ($block['type'] === 'quote'): ?>
                                <blockquote class="ns-quote"><p><?= news_inline($block['text']) ?></p></blockquote>
                            <?php elseif ($block['type'] === 'list'): ?>
                                <ul class="ns-list">
                                    <?php foreach ($block['items'] as $item): ?><li><?= news_inline($item) ?></li><?php endforeach; ?>
                                </ul>
                            <?php elseif ($block['type'] === 'numbered'): ?>
                                <ol class="ns-num-list">
                                    <?php foreach ($block['items'] as $item): ?><li><?= news_inline($item) ?></li><?php endforeach; ?>
                                </ol>
                            <?php else: ?>
                                <p><?= news_inline($block['text']) ?></p>
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <div class="ns-share">
                            <p>Share with friends:</p>
                            <div class="ns-share-icons">
                                <a href="https://www.instagram.com/kanattuly.br2/" aria-label="Our Instagram" target="_blank" rel="noopener noreferrer"><img src="<?= e(url('static/img/instagram-icon.svg')) ?>" alt=""></a>
                            </div>
                        </div>

                        <?php if ($neighbours['older'] || $neighbours['newer']): ?>
                            <nav class="ns-neighbours" aria-label="More articles">
                                <?php if ($neighbours['newer']): ?>
                                    <a href="<?= e($articleLink($neighbours['newer']['slug'])) ?>" class="ns-neighbour">
                                        <span class="ns-arrow ns-arrow-prev" aria-hidden="true"></span>
                                        <span><small>Newer</small><?= e($neighbours['newer']['title']) ?></span>
                                    </a>
                                <?php else: ?><span></span><?php endif; ?>
                                <?php if ($neighbours['older']): ?>
                                    <a href="<?= e($articleLink($neighbours['older']['slug'])) ?>" class="ns-neighbour is-older">
                                        <span><small>Older</small><?= e($neighbours['older']['title']) ?></span>
                                        <span class="ns-arrow ns-arrow-next" aria-hidden="true"></span>
                                    </a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    </section>
                </article>
            <?php endif; ?>

            <?php if ($latest): ?>
                <div class="ns-other-news">
                    <section class="container ns-other-news-inner">
                        <h2 class="section-title"><?= $article ? 'Other news' : 'Latest news' ?></h2>
                        <div class="news-cards-grid">
                            <?php foreach ($latest as $item): ?>
                                <a href="<?= e($articleLink($item['slug'])) ?>" class="news-tile">
                                    <div class="news-tile-img">
                                        <?php if ($image = news_image($item['image_path'])): ?><img src="<?= e(url($image)) ?>" alt="" loading="lazy"><?php endif; ?>
                                    </div>
                                    <div class="news-tile-content">
                                        <div class="marker-date">
                                            <span class="marker">News</span>
                                            <time datetime="<?= e(date('Y-m-d', strtotime($item['published_at']))) ?>"><?= e(news_date_long($item['published_at'])) ?></time>
                                        </div>
                                        <h3 class="news-tile-title"><?= e($item['title']) ?></h3>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                </div>
            <?php endif; ?>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
