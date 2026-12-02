<?php
require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../includes/news.php';
require __DIR__ . '/../includes/pagination.php';

require_admin();

const ADMIN_NEWS_PER_PAGE = 10;

$statusFilter = $_GET['state'] ?? '';
$statusFilter = in_array($statusFilter, ['published', 'draft'], true) ? $statusFilter : '';
$where = match ($statusFilter) {
    'published' => 'WHERE n.is_published = 1',
    'draft'     => 'WHERE n.is_published = 0',
    default     => '',
};

$total = (int) db()->query("SELECT COUNT(*) FROM news_articles n $where")->fetchColumn();
$totalPages = total_pages($total, ADMIN_NEWS_PER_PAGE);
$page = min(query_page(), max(1, $totalPages));
$offset = ($page - 1) * ADMIN_NEWS_PER_PAGE;

$articles = db()->query(
    "SELECT n.id, n.slug, n.title, n.is_published, n.published_at, n.updated_at, u.name AS author_name
     FROM news_articles n
     JOIN users u ON u.id = n.author_id
     $where
     ORDER BY COALESCE(n.published_at, n.created_at) DESC, n.id DESC
     LIMIT " . ADMIN_NEWS_PER_PAGE . " OFFSET $offset"
)->fetchAll();

$messages = [
    'created'         => ['success', 'Article created.'],
    'updated'         => ['success', 'Article updated.'],
    'deleted'         => ['success', 'Article deleted.'],
    'invalid_request' => ['error', 'The request could not be completed. Please try again.'],
    'not_found'       => ['error', 'That article no longer exists.'],
];
$notice = $messages[$_GET['status'] ?? ''] ?? null;

$adminActive = 'news';
$pageTitle = 'Manage news · KBTU culturist';
require __DIR__ . '/../includes/header.php';
?>
        <main class="admin-section">
            <div class="container">
                <div class="catalog-heading">
                    <p class="eyebrow">Admin</p>
                    <h1 class="section-title">News</h1>
                </div>

                <?php require __DIR__ . '/_nav.php'; ?>

                <?php if ($notice): ?>
                    <div class="form-alert <?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
                <?php endif; ?>

                <div class="admin-card">
                    <div class="page-actions">
                        <h2>Articles (<?= $total ?>)</h2>
                        <a href="news_form.php" class="btn btn-navy">Add article</a>
                    </div>

                    <nav class="admin-filter" aria-label="Filter by status">
                        <?php foreach (['' => 'All', 'published' => 'Published', 'draft' => 'Drafts'] as $value => $label): ?>
                            <a href="news.php<?= $value !== '' ? '?state=' . e($value) : '' ?>" class="<?= $statusFilter === $value ? 'is-active' : '' ?>"<?= $statusFilter === $value ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                        <?php endforeach; ?>
                    </nav>

                    <?php if (!$articles): ?>
                        <div class="empty-state">No articles here yet.</div>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Author</th>
                                        <th>Status</th>
                                        <th>Published</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($articles as $article): ?>
                                        <?php $isLive = $article['is_published'] && $article['published_at'] && strtotime($article['published_at']) <= time(); ?>
                                        <tr>
                                            <td><?= e(news_excerpt($article['title'], 60)) ?></td>
                                            <td><?= e($article['author_name']) ?></td>
                                            <td>
                                                <span class="status-pill <?= $article['is_published'] ? 'is-active' : 'is-inactive' ?>">
                                                    <?= $article['is_published'] ? ($isLive ? 'Published' : 'Scheduled') : 'Draft' ?>
                                                </span>
                                            </td>
                                            <td><?= e($article['published_at'] ? date('d.m.Y H:i', strtotime($article['published_at'])) : '—') ?></td>
                                            <td>
                                                <?php if ($isLive): ?>
                                                    <a class="text-link" href="<?= e(url('news-single.php?slug=' . rawurlencode($article['slug']))) ?>" target="_blank" rel="noopener">View</a>
                                                    &nbsp;·&nbsp;
                                                <?php endif; ?>
                                                <a class="text-link" href="news_form.php?id=<?= (int) $article['id'] ?>">Edit</a>
                                                &nbsp;·&nbsp;
                                                <form action="news_delete.php" method="post" class="inline-delete" onsubmit="return confirm('Delete this article? This cannot be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int) $article['id'] ?>">
                                                    <button type="submit" class="link-button">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= render_pagination($page, $totalPages, ['state' => $statusFilter], 'news.php') ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
