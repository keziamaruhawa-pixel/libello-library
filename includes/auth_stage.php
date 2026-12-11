<?php /* Left-hand "garden library" panel shared by login.php and register.php */
$__shelf = [
  ['c1',112,'Becoming'],['c3',96,'Sapiens'],['c5',126,'Emma'],['c2',104,'1984'],['c7',118,'Dune'],
  ['c4',90,'Educated'],['c6',122,'Ulysses'],['c8',100,'Rebecca'],['c1',108,'Persuasion'],['c2',124,'Middlemarch'],
  ['c5',94,'Walden'],['c3',116,'Frankenstein'],['c7',102,'Beloved'],['c4',120,'Jane Eyre'],
];
?>
<aside class="stage">
    <div class="brand">
        <div class="logo">L</div>
        <div><b>Libello</b><small>Library System</small></div>
    </div>

    <div class="hero">
        <h1><?= htmlspecialchars($stage_title ?? 'Where every book is a quiet garden.') ?></h1>
        <div class="quote" aria-live="polite"></div>
        <div class="dots"></div>
    </div>

    <div class="shelf-wrap" aria-hidden="true">
        <div class="shelf">
            <?php foreach ($__shelf as [$cls, $h, $t]): ?>
            <div class="book <?= $cls ?>" style="height:<?= $h ?>px;width:<?= 24 + ($h % 5) * 3 ?>px"><span><?= htmlspecialchars($t) ?></span><div class="tag"><?= htmlspecialchars($t) ?></div></div>
            <?php endforeach; ?>
        </div>
    </div>
</aside>
