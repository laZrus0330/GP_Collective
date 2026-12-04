<?php
declare(strict_types=1);

/**
 * admin/includes/views/footer.php — Admin Dashboard Shell Footer
 *
 * Closes the layout containers opened in header.php, outputs
 * the bottom footer bar, and includes vanilla JavaScript for
 * responsive interaction and UI states.
 */
?>
            </div><!-- /.admin-content-inner -->
        </main><!-- /#main-content -->

        <footer class="admin-footer">
            <div class="admin-footer__inner">
                <span class="admin-footer__copy">
                    &copy; <?= date('Y') ?> <strong>GP Collective</strong> — Caraga State University Merchandise & Essentials
                </span>
                <span class="admin-footer__meta">
                    Campus Store Admin &bull; CSU Main & Cabadbaran
                </span>
            </div>
        </footer>
    </div><!-- /.admin-main-wrapper -->
</div><!-- /.admin-layout -->

<!-- Vanilla JavaScript (offline-capable, no CDNs or external dependencies) -->
<script src="../assets/js/forms.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // ── Mobile Sidebar Drawer Toggle ──
    const sidebar = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const toggleBtn = document.getElementById('sidebar-toggle-btn');
    const closeBtn = document.getElementById('sidebar-close-btn');

    function openSidebar() {
        if (sidebar && backdrop) {
            sidebar.classList.add('admin-sidebar--open');
            backdrop.classList.add('admin-sidebar-backdrop--active');
            document.body.classList.add('sidebar-locked');
        }
    }

    function closeSidebar() {
        if (sidebar && backdrop) {
            sidebar.classList.remove('admin-sidebar--open');
            backdrop.classList.remove('admin-sidebar-backdrop--active');
            document.body.classList.remove('sidebar-locked');
        }
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', openSidebar);
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', closeSidebar);
    }
    if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
    }

    // Close on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar && sidebar.classList.contains('admin-sidebar--open')) {
            closeSidebar();
        }
    });

    // ── Flash Messages Auto-dismiss & Close ──
    document.querySelectorAll('.flash').forEach(function (flash) {
        const closeBtn = flash.querySelector('.flash__close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                flash.style.opacity = '0';
                flash.style.transform = 'translateY(-6px)';
                setTimeout(function () {
                    flash.remove();
                }, 200);
            });
        }

        // Success and info hide after 5 s (paused while hovered or focused);
        // errors and warnings stay until closed.
        if (flash.classList.contains('flash--success') || flash.classList.contains('flash--info')) {
            let timer = null;
            const hide = function () {
                if (!flash.parentElement) return;
                flash.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                flash.style.opacity = '0';
                flash.style.transform = 'translateY(-6px)';
                setTimeout(function () { flash.remove(); }, 300);
            };
            const start = function () { clearTimeout(timer); timer = setTimeout(hide, 5000); };
            const stop  = function () { clearTimeout(timer); };
            flash.addEventListener('mouseenter', stop);
            flash.addEventListener('mouseleave', start);
            flash.addEventListener('focusin', stop);
            flash.addEventListener('focusout', start);
            start();
        }
    });

    // ── Confirm destructive actions: data-confirm="Delete X? This can't be undone." ──
    // On a <form> it asks on submit (also for buttons outside it with form="id");
    // on a link or button it asks on click.
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        const eventName = (el.tagName === 'FORM') ? 'submit' : 'click';
        el.addEventListener(eventName, function (e) {
            if (!confirm(el.getAttribute('data-confirm') || 'Continue?')) {
                e.preventDefault();
            }
        });
    });
});
</script>
</body>
</html>
