        </div><!-- end konten-inner -->
    </div><!-- end konten col -->
</div><!-- end row -->
</div><!-- end container-fluid -->

<style>
.site-footer {
    background:
        repeating-linear-gradient(90deg, rgba(0,0,0,.06) 0 2px, transparent 2px 9px),
        linear-gradient(90deg, #351322, #562037);
    color: #e0d7ba; padding: 16px 24px; text-align: center;
    border-top: 3px solid #91724c; font-size: .85rem; letter-spacing: .3px;
}
.site-footer .quote { font-family: 'Caveat', cursive; font-size: 1.15rem; color: #d9c893; margin-bottom: 2px; }
.site-footer strong { color: #baa87c; }
.site-footer a { color: #baa87c; text-decoration: none; margin: 0 6px; }
.site-footer a:hover { color: #f0e7c6; text-decoration: underline; }
</style>

<footer class="site-footer">
    <div class="quote">“A room without books is like a body without a soul.” — Cicero</div>
    &copy; <?= date('Y') ?> &nbsp;|&nbsp; Library System &mdash; Powered by <strong>Libello Team</strong>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.datepicker').forEach(function (input) {
        if (input.tagName === 'INPUT' && input.type === 'text') {
            input.setAttribute('type', 'date');
        }
    });
});
</script>
</body>
</html>
