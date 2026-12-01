        </div>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <div class="footer-brand">
                <span class="footer-title">Atlas Negara Dunia</span>
                <span class="footer-sep">·</span>
                <span class="footer-desc">Aplikasi Web PHP Native cURL REST Client tanpa database</span>
            </div>
            <div class="footer-meta">
                <span>Sumber Data: <a href="https://restcountries.com" target="_blank" rel="noopener noreferrer">REST Countries API v3.1</a></span>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var btn = document.getElementById('navToggle');
            var nav = document.getElementById('siteNav');
            if (btn && nav) {
                btn.addEventListener('click', function () {
                    var open = nav.classList.toggle('is-open');
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
            }
        })();
    </script>
</body>
</html>
