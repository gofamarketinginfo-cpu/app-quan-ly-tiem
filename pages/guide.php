<?php
/** Hướng dẫn sử dụng theo ngành (trang công khai, v1.15.0). ?p=guide = chọn ngành, &nganh=<key> = hướng dẫn của ngành đó. */
require __DIR__ . '/../inc/guides.php';

$zalo = setting('zalo');
$hotline = setting('hotline');
$u = current_user();
$req = $_GET['nganh'] ?? '';
$key = $req !== '' && isset(INDUSTRIES[INDUSTRY_ALIASES[$req] ?? $req]) ? industry_key($req) : '';
$ind = $key ? INDUSTRIES[$key] : null;
$title = $ind ? 'Hướng dẫn sử dụng cho ' . $ind['name'] : 'Hướng dẫn sử dụng';
?><!DOCTYPE html>
<html lang="vi">
<head>
<?php head_tags($title . ' · ' . brand()); ?>
<meta name="description" content="<?= h($ind ? 'Hướng dẫn từng bước dùng ' . brand() . ' cho ' . $ind['name'] . ': ' . GUIDES[$key]['for'] : 'Hướng dẫn sử dụng ' . brand() . ' cho từng ngành: bán lẻ, ăn uống, salon, spa, phòng khám, phòng tập.') ?>">
</head>
<body class="home guide-page">
<header class="ghead">
  <nav class="hnav">
    <a class="logo" href="index.php"><?= brand_html() ?></a>
    <span class="hnav-r">
      <?php if ($zalo): ?><a class="hnav-zalo" href="<?= h(zalo_link($zalo)) ?>" target="_blank" rel="noopener" title="Nhắn Zalo hỗ trợ"><i>Zalo</i><span>Hỗ trợ</span></a><?php endif; ?>
      <?php if ($u): ?>
        <a class="btn small" href="<?= url('dashboard') ?>">Vào tiệm của tôi</a>
      <?php else: ?>
        <a class="login-link" href="<?= url('login') ?>">Đăng nhập</a><a class="btn small" href="<?= url('register', $key ? ['nganh' => $key] : []) ?>">Đăng ký miễn phí</a>
      <?php endif; ?>
    </span>
  </nav>
</header>

<main class="wrap guide">
<?php if (!$ind): ?>
  <section class="sec">
    <div class="sec-head"><span class="kicker">Hướng dẫn sử dụng</span><h1 class="gh1">Chọn ngành của bạn để xem hướng dẫn</h1><p>Mỗi ngành có một bản hướng dẫn riêng, từ lúc tạo tiệm đến công việc hằng ngày và cuối tháng. Đọc khoảng 5 phút.</p></div>
    <div class="indgroups">
      <?php foreach (industries_by_group() as $g => $list): ?>
        <div class="indgroup">
          <div class="indgroup-head"><i><?= INDUSTRY_GROUPS[$g]['icon'] ?></i><h3><?= h(INDUSTRY_GROUPS[$g]['name']) ?></h3></div>
          <?php foreach ($list as $k => $it): ?>
            <a class="indrow" href="<?= url('guide', ['nganh' => $k]) ?>"><i><?= $it['icon'] ?></i><span><b><?= h($it['name']) ?></b><small>Hướng dẫn cho <?= h(mb_strtolower($it['desc'])) ?></small></span><em>→</em></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php else:
    $sections = guide_sections($key);
?>
  <p class="gback noprint"><a href="<?= url('guide') ?>">← Tất cả ngành</a></p>
  <div class="ghero">
    <span class="gico"><?= $ind['icon'] ?></span>
    <div>
      <span class="kicker">Hướng dẫn sử dụng</span>
      <h1 class="gh1"><?= h($ind['name']) ?></h1>
      <p>Dành cho: <?= h(GUIDES[$key]['for']) ?></p>
    </div>
  </div>

  <nav class="gtoc noprint" aria-label="Mục lục">
    <?php foreach ($sections as $i => [$st]): ?><a href="#muc-<?= $i + 1 ?>"><?= h($st) ?></a><?php endforeach; ?>
    <a href="#" onclick="window.print();return false">🖨 In hướng dẫn</a>
  </nav>

  <?php foreach ($sections as $i => [$st, $type, $rows]): ?>
    <section class="gsec" id="muc-<?= $i + 1 ?>">
      <h2><?= h($st) ?></h2>
      <?php if ($type === 'steps'): ?>
        <ol class="gsteps"><?php foreach ($rows as $r): ?><li><?= $r ?></li><?php endforeach; ?></ol>
      <?php elseif ($type === 'cards'): ?>
        <div class="gcards"><?php foreach ($rows as [$ic, $ct, $cd]): ?><div class="gcard"><i><?= $ic ?></i><div><b><?= $ct ?></b><p><?= $cd ?></p></div></div><?php endforeach; ?></div>
      <?php else: ?>
        <ul class="gtips"><?php foreach ($rows as $r): ?><li><?= $r ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>

  <div class="gcta noprint">
    <b>Cần giúp thêm?</b>
    <p>Bấm nút <b>Hỗ trợ</b> trong app<?= $zalo ? ' hoặc nhắn Zalo cho chúng tôi' : '' ?>, chúng tôi hướng dẫn miễn phí.</p>
    <p>
      <?php if (!$u): ?><a class="btn big" href="<?= url('register', ['nganh' => $key]) ?>">Tạo tiệm <?= h($ind['name']) ?> miễn phí →</a><?php endif; ?>
      <?php if ($zalo): ?><a class="btn alt" href="<?= h(zalo_link($zalo)) ?>" target="_blank" rel="noopener">Nhắn Zalo hỗ trợ</a><?php endif; ?>
    </p>
  </div>
<?php endif; ?>
</main>
<footer class="foot">
  <?= h(brand()) ?>
  <?php if ($hotline): ?> · Hotline: <a href="tel:<?= h($hotline) ?>"><?= h($hotline) ?></a><?php endif; ?>
  · <a href="index.php">Trang chủ</a> · <a href="<?= url('guide') ?>">Hướng dẫn sử dụng</a>
  · <a href="<?= url('privacy') ?>">Chính sách bảo mật</a> · <a href="<?= url('terms') ?>">Điều khoản sử dụng</a>
</footer>
</body>
</html>
