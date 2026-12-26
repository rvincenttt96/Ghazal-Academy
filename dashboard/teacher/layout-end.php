            </main> <!-- .main-content -->
        </div> <!-- .main-content-wrapper -->
    </div> <!-- .dashboard-layout -->

<script src="../../assets/js/bootstrap.min.js"></script>
<script src="/assets/js/liquid-glass.js?v=lg24"></script>
<script src="/assets/js/messenger-global.js?v=mg10"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('mobileMenuToggle');
    const drawer = document.getElementById('mobileSidebar');
    const closeBtn = document.getElementById('mobileSidebarClose');
    if (!toggleBtn || !drawer) return;

    const backdrop = document.createElement('div');
    backdrop.id = 'mobileSidebarBackdrop';
    backdrop.className = 'sidebar-backdrop';
    document.body.appendChild(backdrop);

    function setOpen(open) {
        drawer.classList.toggle('show', open);
        backdrop.classList.toggle('show', open);
        toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        document.documentElement.style.overflow = open ? 'hidden' : '';
        document.body.style.overflow = open ? 'hidden' : '';
    }

    toggleBtn.addEventListener('click', function (e) {
        e.preventDefault();
        setOpen(!drawer.classList.contains('show'));
    });

    if (closeBtn) {
        closeBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            setOpen(false);
            toggleBtn.focus();
        });
    }

    backdrop.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        setOpen(false);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && drawer.classList.contains('show')) {
            setOpen(false);
            toggleBtn.focus();
        }
    });

    drawer.querySelectorAll('.nav-item').forEach(function (item) {
        item.addEventListener('click', function () {
            setOpen(false);
        });
    });
});
</script>
</body>
</html>
