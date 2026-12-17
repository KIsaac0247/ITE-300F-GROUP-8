</main>

<?php $loggedUser = currentUser(); ?>
<?php if ($loggedUser): ?>
<div class="floating-search-widget no-print" id="floatingSearchWidget">
    <div class="floating-search-results" id="floatingSearchResults" style="display:none;"></div>
    <div class="floating-search-bar" id="floatingSearchBar">
        <button type="button" class="floating-search-toggle" id="floatingSearchToggle" title="<?= $loggedUser['role'] === 'student' ? 'Search room / hostel' : 'Search student / room' ?>" aria-label="Open Quick Search">&#128269;</button>
        <input type="text"
               id="floatingSearchInput"
               placeholder="<?= $loggedUser['role'] === 'student' ? 'Search room / hostel...' : 'Search student / room...' ?>"
               autocomplete="off">
        <button type="button" id="floatingSearchClose" title="Minimize Search" aria-label="Minimize Search">&times;</button>
    </div>
</div>
<script>
(function() {
    var widget = document.getElementById('floatingSearchWidget');
    var toggleBtn = document.getElementById('floatingSearchToggle');
    var input = document.getElementById('floatingSearchInput');
    var resultsBox = document.getElementById('floatingSearchResults');
    var closeBtn = document.getElementById('floatingSearchClose');
    if (!widget || !toggleBtn || !input || !resultsBox) return;

    var timer = null;
    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function openSearch() {
        widget.classList.add('expanded');
        setTimeout(function() { input.focus(); }, 60);
    }

    function collapseSearch() {
        input.value = '';
        resultsBox.style.display = 'none';
        resultsBox.innerHTML = '';
        widget.classList.remove('expanded');
    }

    toggleBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        if (!widget.classList.contains('expanded')) {
            openSearch();
        } else {
            input.focus();
        }
    });

    if (closeBtn) {
        closeBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            collapseSearch();
        });
    }

    input.addEventListener('input', function() {
        var q = input.value.trim();
        clearTimeout(timer);
        if (q.length < 2) {
            resultsBox.style.display = 'none';
            resultsBox.innerHTML = '';
            return;
        }
        timer = setTimeout(function() {
            fetch('<?= e(BASE_URL) ?>/api/index.php?q=' + encodeURIComponent(q))
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    var items = data.results || [];
                    if (items.length === 0) {
                        resultsBox.innerHTML = '<div class="fs-empty">No matching records found.</div>';
                    } else {
                        resultsBox.innerHTML = items.map(function(item) {
                            return '<a class="fs-item" href="' + escapeHtml(item.url) + '">' +
                                '<span class="fs-tag">' + escapeHtml(item.category) + '</span>' +
                                '<div class="fs-title">' + escapeHtml(item.title) + '</div>' +
                                '<div class="fs-sub">' + escapeHtml(item.subtitle) + '</div>' +
                            '</a>';
                        }).join('');
                    }
                    resultsBox.style.display = 'block';
                })
                .catch(function() {
                    resultsBox.style.display = 'none';
                });
        }, 220);
    });

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            collapseSearch();
        }
    });

    document.addEventListener('click', function(e) {
        if (!widget.contains(e.target)) {
            if (input.value.trim() === '') {
                collapseSearch();
            } else {
                resultsBox.style.display = 'none';
            }
        }
    });
})();
</script>
<?php endif; ?>

<footer class="footer">
    <div class="container">
        <p><?= e(APP_NAME) ?> &mdash; Software Engineering Group Project (<?= e(getCurrentAcademicYear()) ?>)</p>
    </div>
</footer>
<script>
(function() {
    var eyeOpenSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
    var eyeOffSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';

    document.addEventListener('DOMContentLoaded', function() {
        var pwInputs = document.querySelectorAll('input[type="password"]');
        pwInputs.forEach(function(inp) {
            if (inp.parentElement && inp.parentElement.classList.contains('password-field-wrap')) return;
            var wrap = document.createElement('div');
            wrap.className = 'password-field-wrap';
            inp.parentNode.insertBefore(wrap, inp);
            wrap.appendChild(inp);

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pw-toggle-btn';
            btn.setAttribute('aria-label', 'Show password');
            btn.title = 'Show / Hide Password';
            btn.innerHTML = eyeOpenSvg;

            btn.addEventListener('click', function() {
                var isHidden = (inp.type === 'password');
                inp.type = isHidden ? 'text' : 'password';
                btn.innerHTML = isHidden ? eyeOffSvg : eyeOpenSvg;
                btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
                inp.focus();
            });

            wrap.appendChild(btn);
        });
    });
})();
</script>
</body>
</html>
