<?php
// reviews.php
// Make sure $reviews is populated from your database, e.g. SELECT * FROM reviews ORDER BY date DESC
?>

<div class="card mb-4">
    <div class="card-header bg-dark text-white">
        Book Reviews & Ratings
    </div>
    <div class="card-body">
        <table class="table table-striped table-hover">
            <thead class="table-dark">
                <tr>
                    <th>Book Title</th>
                    <th>Reviewer</th>
                    <th>Rating</th>
                    <th>Comment</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($reviews)): ?>
                    <?php foreach ($reviews as $rev): ?>
                        <tr>
                            <td><?= htmlspecialchars($rev['book_title']) ?></td>
                            <td><?= htmlspecialchars($rev['user_name']) ?></td>
                            <td>
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <?= $i <= $rev['rating'] ? '' : '☆' ?>
                                <?php endfor; ?>
                            </td>
                            <td><?= htmlspecialchars($rev['comment']) ?></td>
                            <td><?= htmlspecialchars($rev['date']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted">No book reviews available.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>