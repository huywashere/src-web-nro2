<?php
require_once __DIR__ . '/Controllers/Connections.php';
require_once __DIR__ . '/Controllers/Sessions.php';

$forumError = '';
$topicId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$preview = $conn === null && in_array($_SERVER['HTTP_HOST'] ?? '', ['127.0.0.1:8001', 'localhost:8001'], true);
if (empty($_SESSION['forum_csrf'])) {
    $_SESSION['forum_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_Login === null || $conn === null) {
        $forumError = 'Vui lòng đăng nhập để tham gia diễn đàn.';
    } elseif (!hash_equals($_SESSION['forum_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $forumError = 'Phiên gửi bài đã hết hạn. Vui lòng tải lại trang.';
    } elseif (isset($_POST['moderate'])) {
        if ((int)($_Admin ?? 0) !== 1) {
            http_response_code(403);
            $forumError = 'Chỉ quản trị viên được quản lý bài viết.';
        } else {
            $target = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
            $action = (string)$_POST['moderate'];
            try {
                if (!$target || !in_array($action, ['pin', 'unpin', 'hide', 'show', 'hide_reply', 'show_reply'], true)) {
                    throw new RuntimeException('Invalid moderation request');
                }
                if ($action === 'pin' || $action === 'unpin') {
                    $stmt = $conn->prepare('UPDATE web_forum_topics SET is_pinned = ? WHERE id = ?');
                    $stmt->execute([$action === 'pin' ? 1 : 0, $target]);
                } elseif ($action === 'hide' || $action === 'show') {
                    $stmt = $conn->prepare('UPDATE web_forum_topics SET is_hidden = ? WHERE id = ?');
                    $stmt->execute([$action === 'hide' ? 1 : 0, $target]);
                } else {
                    $stmt = $conn->prepare('UPDATE web_forum_replies SET is_hidden = ? WHERE id = ? AND topic_id = ?');
                    $stmt->execute([$action === 'hide_reply' ? 1 : 0, $target, $topicId]);
                }
                header('Location: /Forum.php' . ($topicId ? '?id=' . $topicId : ''));
                exit;
            } catch (Throwable $error) {
                error_log('Forum moderation failed: ' . $error->getMessage());
                $forumError = 'Không thể cập nhật bài viết.';
            }
        }
    } else {
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if (strlen($body) < 10 || strlen($body) > 5000 || ($topicId === 0 && (strlen($title) < 5 || strlen($title) > 120))) {
            $forumError = 'Tiêu đề cần 5–120 ký tự và nội dung cần 10–5.000 ký tự.';
        } else {
            try {
                if ($topicId > 0) {
                    $exists = $conn->prepare('SELECT id FROM web_forum_topics WHERE id = ?');
                    $exists->execute([$topicId]);
                    if (!$exists->fetchColumn()) {
                        throw new RuntimeException('Chủ đề không tồn tại.');
                    }
                    $stmt = $conn->prepare('INSERT INTO web_forum_replies (topic_id, account_id, body) VALUES (?, ?, ?)');
                    $stmt->execute([$topicId, (int)$_Id, $body]);
                    $conn->prepare('UPDATE web_forum_topics SET updated_at = NOW() WHERE id = ?')->execute([$topicId]);
                    $destination = '/Forum.php?id=' . $topicId;
                } else {
                    $stmt = $conn->prepare('INSERT INTO web_forum_topics (account_id, title, body) VALUES (?, ?, ?)');
                    $stmt->execute([(int)$_Id, $title, $body]);
                    $destination = '/Forum.php?id=' . $conn->lastInsertId();
                }
                $_SESSION['forum_csrf'] = bin2hex(random_bytes(32));
                header('Location: ' . $destination);
                exit;
            } catch (Throwable $error) {
                error_log('Forum post failed: ' . $error->getMessage());
                $forumError = 'Chưa gửi được bài viết. Vui lòng thử lại sau.';
            }
        }
    }
}

$topics = [];
$topic = null;
$replies = [];
if ($conn !== null) {
    try {
        if ($topicId > 0) {
            $stmt = $conn->prepare('SELECT t.id, t.title, t.body, t.created_at, t.is_pinned, t.is_hidden, a.id AS author_id, a.username, a.is_admin FROM web_forum_topics t JOIN account a ON a.id = t.account_id WHERE t.id = ? AND (t.is_hidden = 0 OR ? = 1)');
            $stmt->execute([$topicId, (int)($_Admin ?? 0)]);
            $topic = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($topic) {
                $stmt = $conn->prepare('SELECT r.id, r.body, r.created_at, r.is_hidden, a.id AS author_id, a.username, a.is_admin FROM web_forum_replies r JOIN account a ON a.id = r.account_id WHERE r.topic_id = ? AND (r.is_hidden = 0 OR ? = 1) ORDER BY r.id ASC LIMIT 100');
                $stmt->execute([$topicId, (int)($_Admin ?? 0)]);
                $replies = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } else {
            $stmt = $conn->prepare('SELECT t.id, t.title, t.body, t.updated_at, t.is_pinned, t.is_hidden, a.id AS author_id, a.username, a.is_admin, (SELECT COUNT(*) FROM web_forum_replies r WHERE r.topic_id = t.id AND r.is_hidden = 0) AS reply_count FROM web_forum_topics t JOIN account a ON a.id = t.account_id WHERE t.is_hidden = 0 OR ? = 1 ORDER BY t.is_pinned DESC, t.updated_at DESC, t.id DESC LIMIT 30');
            $stmt->execute([(int)($_Admin ?? 0)]);
            $topics = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $error) {
        error_log('Forum read failed: ' . $error->getMessage());
        $forumError = 'Diễn đàn tạm chưa khả dụng.';
    }
} elseif ($preview) {
    $topics = [
        ['id' => 1, 'title' => 'Chào mừng đến với diễn đàn Ngọc Rồng 2', 'body' => 'Nơi trao đổi kinh nghiệm chơi game và gặp gỡ cộng đồng.', 'username' => 'Admin', 'author_id' => 1, 'is_admin' => 1, 'is_pinned' => 1, 'is_hidden' => 0, 'updated_at' => date('Y-m-d H:i:s'), 'reply_count' => 3],
        ['id' => 2, 'title' => 'Hướng dẫn tân thủ', 'body' => 'Các mẹo bắt đầu hành trình và phát triển nhân vật.', 'username' => 'chienbinh', 'author_id' => 42, 'is_admin' => 0, 'is_pinned' => 0, 'is_hidden' => 0, 'updated_at' => date('Y-m-d H:i:s', time() - 3600), 'reply_count' => 0],
    ];
    if ($topicId > 0) {
        $topic = $topics[$topicId - 1] ?? null;
    }
}

function forumText(string $text): string
{
    return nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
}

function forumAvatar(int $accountId, bool $admin = false): string
{
    $number = $admin ? 13 : 5 + (abs($accountId) % 9);
    return '/Assets/Images/avatar' . $number . '.png';
}

include __DIR__ . '/Controllers/Header.php';
?>
<style>
.forum-shell{max-width:920px;margin:18px auto 35px;padding:20px;background:#fff0d8;border:3px solid #b3431a;border-radius:18px;box-shadow:0 8px 22px #411b1b3d;color:#4a2412}
.forum-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-bottom:2px solid #e0ae69;padding-bottom:13px;margin-bottom:16px}
.forum-heading h1{font-size:1.7rem;margin:0;color:#a9280f;font-weight:800}
.forum-pill{display:inline-block;background:#ffe0a3;border:1px solid #dc8d46;border-radius:30px;padding:5px 11px;font-size:.82rem;font-weight:700;color:#80370f}
.forum-card{display:block;background:#fffaf0;border:1px solid #e7b474;border-radius:14px;padding:16px;margin:11px 0;text-decoration:none;color:#552711;box-shadow:0 3px 0 #e4bd8b}
.forum-card:hover{color:#552711;border-color:#bb4a1b;background:#fff4dd}
.forum-card h2{font-size:1.13rem;font-weight:800;color:#a42b10;margin:0 0 7px}
.forum-meta{color:#825e47;font-size:.83rem}
.forum-card p{margin:8px 0 0;line-height:1.5}
.forum-entry{display:flex;align-items:flex-start;gap:14px}
.forum-entry-main{min-width:0;flex:1}
.forum-avatar-frame{display:flex;align-items:center;justify-content:center;flex:0 0 58px;width:58px;height:58px;border:3px solid #bd581d;border-radius:15px;background:linear-gradient(135deg,#fff0ab,#e89b47);box-shadow:0 0 0 3px #ffe8a8,inset 0 0 0 2px #7f3217,0 3px 7px #4d210c55;overflow:hidden}
.forum-avatar-frame img{width:50px;height:50px;object-fit:contain}
.forum-avatar-frame.is-admin{border-color:#e0ad20;background:linear-gradient(135deg,#fff8cb,#ffcc51);box-shadow:0 0 0 3px #fff0a1,inset 0 0 0 2px #9c5110,0 3px 9px #99650077}
.forum-role{display:inline-block;margin-left:6px;border-radius:8px;padding:1px 7px;background:#e4d4bc;color:#654229;font-size:.7rem;font-weight:800}
.forum-role.is-admin{background:#ad2612;color:#fff3c1}
.forum-pin{display:inline-block;margin-right:6px;color:#a62713;font-size:.78rem;font-weight:800}
.forum-mod{display:flex;gap:7px;flex-wrap:wrap;margin-top:10px}
.forum-mod button{border:1px solid #bd7745;border-radius:7px;background:#fff3d6;color:#72300f;padding:4px 9px;font-size:.78rem;font-weight:700}
.forum-hidden{opacity:.65}
.forum-button{display:inline-block;border:2px solid #8f1c0b;border-radius:11px;padding:9px 17px;background:linear-gradient(#ffae3e,#de5723);color:#3f1d0a;font-weight:800;box-shadow:inset 0 2px #ffe293;text-decoration:none}
.forum-button:hover{color:#3f1d0a;filter:brightness(1.08)}
.forum-form{background:#fff8e9;border:1px solid #e0ae69;border-radius:14px;padding:16px;margin-top:20px}
.forum-form h2{font-size:1.15rem;color:#a42b10;font-weight:800}
.forum-form label{font-weight:700;margin-bottom:5px}
.forum-form input,.forum-form textarea{width:100%;border:2px solid #dca15d;border-radius:8px;padding:10px;background:#fffdf8;color:#44220e}
.forum-form textarea{min-height:130px;resize:vertical}
@media(max-width:600px){.forum-shell{margin:10px 4px;padding:13px}.forum-heading h1{font-size:1.38rem}}
</style>
<main class="forum-shell">
    <div class="forum-heading">
        <div><span class="forum-pill">CỘNG ĐỒNG NRO 2</span><h1>Diễn đàn Ngọc Rồng 2</h1></div>
        <?php if ($topicId > 0): ?><a class="forum-button" href="/Forum.php">← Tất cả chủ đề</a><?php endif; ?>
    </div>
    <?php if ($preview): ?><div class="alert alert-info">Bản xem trước local: bài mẫu chỉ để duyệt giao diện; chưa lưu dữ liệu.</div><?php endif; ?>
    <?php if ($forumError !== ''): ?><div class="alert alert-danger"><?= htmlspecialchars($forumError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($topicId > 0): ?>
        <?php if ($topic): ?>
            <article class="forum-card<?= !empty($topic['is_hidden']) ? ' forum-hidden' : '' ?>"><div class="forum-entry"><span class="forum-avatar-frame<?= !empty($topic['is_admin']) ? ' is-admin' : '' ?>"><img src="<?= forumAvatar((int)$topic['author_id'], !empty($topic['is_admin'])) ?>" alt="Avatar"></span><div class="forum-entry-main"><h2><?= htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8') ?></h2><div class="forum-meta">Đăng bởi <?= htmlspecialchars($topic['username'], ENT_QUOTES, 'UTF-8') ?> <span class="forum-role<?= !empty($topic['is_admin']) ? ' is-admin' : '' ?>"><?= !empty($topic['is_admin']) ? 'ADMIN' : 'THÀNH VIÊN' ?></span> · <?= htmlspecialchars($topic['created_at'] ?? $topic['updated_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></div><p><?= forumText($topic['body']) ?></p><?php if ((int)($_Admin ?? 0) === 1): ?><form class="forum-mod" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['forum_csrf'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="target_id" value="<?= (int)$topic['id'] ?>"><button name="moderate" value="<?= !empty($topic['is_pinned']) ? 'unpin' : 'pin' ?>"><?= !empty($topic['is_pinned']) ? 'Bỏ ghim' : 'Ghim' ?></button><button name="moderate" value="<?= !empty($topic['is_hidden']) ? 'show' : 'hide' ?>"><?= !empty($topic['is_hidden']) ? 'Hiện bài' : 'Ẩn bài' ?></button></form><?php endif; ?></div></div></article>
            <h2 class="h5 mt-4">Bình luận (<?= count($replies) ?>)</h2>
            <?php foreach ($replies as $reply): ?><div class="forum-card<?= !empty($reply['is_hidden']) ? ' forum-hidden' : '' ?>"><div class="forum-entry"><span class="forum-avatar-frame<?= !empty($reply['is_admin']) ? ' is-admin' : '' ?>"><img src="<?= forumAvatar((int)$reply['author_id'], !empty($reply['is_admin'])) ?>" alt="Avatar"></span><div class="forum-entry-main"><div class="forum-meta"><?= htmlspecialchars($reply['username'], ENT_QUOTES, 'UTF-8') ?> <span class="forum-role<?= !empty($reply['is_admin']) ? ' is-admin' : '' ?>"><?= !empty($reply['is_admin']) ? 'ADMIN' : 'THÀNH VIÊN' ?></span> · <?= htmlspecialchars($reply['created_at'], ENT_QUOTES, 'UTF-8') ?></div><p><?= forumText($reply['body']) ?></p><?php if ((int)($_Admin ?? 0) === 1): ?><form class="forum-mod" method="post"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['forum_csrf'], ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="target_id" value="<?= (int)$reply['id'] ?>"><button name="moderate" value="<?= !empty($reply['is_hidden']) ? 'show_reply' : 'hide_reply' ?>"><?= !empty($reply['is_hidden']) ? 'Hiện bình luận' : 'Ẩn bình luận' ?></button></form><?php endif; ?></div></div></div><?php endforeach; ?>
        <?php else: ?><p>Không tìm thấy chủ đề.</p><?php endif; ?>
    <?php else: ?>
        <p>Chia sẻ kinh nghiệm, đặt câu hỏi và trò chuyện cùng người chơi.</p>
        <?php foreach ($topics as $item): ?>
            <a class="forum-card<?= !empty($item['is_hidden']) ? ' forum-hidden' : '' ?>" href="/Forum.php?id=<?= (int)$item['id'] ?>"><div class="forum-entry"><span class="forum-avatar-frame<?= !empty($item['is_admin']) ? ' is-admin' : '' ?>"><img src="<?= forumAvatar((int)$item['author_id'], !empty($item['is_admin'])) ?>" alt="Avatar"></span><div class="forum-entry-main"><h2><?php if (!empty($item['is_pinned'])): ?><span class="forum-pin">📌 GHIM</span><?php endif; ?><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></h2><div class="forum-meta"><?= htmlspecialchars($item['username'], ENT_QUOTES, 'UTF-8') ?> <span class="forum-role<?= !empty($item['is_admin']) ? ' is-admin' : '' ?>"><?= !empty($item['is_admin']) ? 'ADMIN' : 'THÀNH VIÊN' ?></span> · <?= htmlspecialchars($item['updated_at'], ENT_QUOTES, 'UTF-8') ?> · <?= (int)$item['reply_count'] ?> bình luận</div><p><?= forumText($item['body']) ?></p></div></div></a>
        <?php endforeach; ?>
        <?php if (!$topics): ?><p>Chưa có chủ đề nào. Hãy mở đầu cuộc trò chuyện!</p><?php endif; ?>
    <?php endif; ?>
    <?php if (($_Login !== null || $preview) && (!$topicId || $topic)): ?>
        <form class="forum-form" method="post" action="/Forum.php<?= $topicId ? '?id=' . $topicId : '' ?>">
            <h2><?= $topicId ? 'Viết bình luận' : 'Tạo chủ đề mới' ?></h2>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['forum_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <?php if (!$topicId): ?><label for="forum-title">Tiêu đề</label><input id="forum-title" name="title" maxlength="120" minlength="5" required class="mb-3"><?php endif; ?>
            <label for="forum-body">Nội dung</label><textarea id="forum-body" name="body" minlength="10" maxlength="5000" required class="mb-3"></textarea>
            <button class="forum-button" type="submit" <?= $preview ? 'disabled' : '' ?>><?= $topicId ? 'Gửi bình luận' : 'Đăng bài' ?></button>
        </form>
    <?php else: ?><p class="mt-3"><a href="/Auth/Login">Đăng nhập</a> để đăng bài và bình luận.</p><?php endif; ?>
</main>
<?php include __DIR__ . '/Controllers/Footer.php'; ?>
