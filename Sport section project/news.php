<?php
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/news.php';
require __DIR__ . '/includes/pagination.php';

$page = query_page();
$result = list_published_news($page);
$totalPages = total_pages($result['total'], NEWS_PER_PAGE);
$articles = $result['items'];

$pageTitle = 'News · KBTU culturist';
require __DIR__ . '/includes/header.php';
?>
        <main class="news-page">
            <div class="news-banner">
                <img src="<?= e(url('static/img/banner-news-bg.jpg')) ?>" alt="">
                <div class="news-banner-content">
                    <nav class="breadcrumbs" aria-label="Breadcrumbs">
                        <a href="<?= e(url('mp.php')) ?>">Home</a>
                        <span aria-hidden="true">/</span>
                    </nav>
                    <h1 class="news-banner-title">News</h1>
                </div>
            </div>

            <div class="container">
                <section class="news-cards-section">
                    <?php if (!$articles): ?>
                        <div class="empty-state"><?= $page > 1 ? 'This page has no news. ' : 'No news has been published yet.' ?>
                            <?php if ($page > 1): ?><a class="text-link" href="<?= e(url('news.php')) ?>">Back to the latest news</a><?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="news-cards-grid">
                            <?php foreach ($articles as $article): ?>
                                <a href="<?= e(url('news-single.php?slug=' . rawurlencode($article['slug']))) ?>" class="news-tile">
                                    <div class="news-tile-img">
                                        <?php if ($image = news_image($article['image_path'])): ?>
                                            <img src="<?= e(url($image)) ?>" alt="" loading="lazy">
                                        <?php endif; ?>
                                    </div>
                                    <div class="news-tile-content">
                                        <div class="marker-date">
                                            <span class="marker">News</span>
                                            <time datetime="<?= e(date('Y-m-d', strtotime($article['published_at']))) ?>"><?= e(news_date_long($article['published_at'])) ?></time>
                                        </div>
                                        <h2 class="news-tile-title"><?= e($article['title']) ?></h2>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?= render_pagination($page, $totalPages, [], url('news.php'), 'news-pagination') ?>
                </section>
            </div>
        </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
