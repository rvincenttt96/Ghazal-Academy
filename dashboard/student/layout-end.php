            </main> <!-- .main-content -->
        </div> <!-- .main-content-wrapper -->
    </div> <!-- .dashboard-layout -->

<script src="/assets/js/liquid-glass.js?v=lg23"></script>
<script src="/assets/js/messenger-global.js?v=mg10"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const mobileMenuToggle = document.getElementById('mobileMenuToggle');
    const mobileSidebar = document.getElementById('mobileSidebar');

    if (mobileMenuToggle && mobileSidebar) {
        const sidebarBackdrop = document.createElement('div');
        sidebarBackdrop.className = 'sidebar-backdrop';
        document.body.appendChild(sidebarBackdrop);

        function openDrawer() {
            mobileSidebar.classList.add('show');
            sidebarBackdrop.classList.add('show');
            mobileMenuToggle.setAttribute('aria-expanded', 'true');
            mobileSidebar.setAttribute('aria-hidden', 'false');
            document.documentElement.style.overflow = 'hidden';
            document.body.style.overflow = 'hidden';
        }

        function closeDrawer() {
            mobileSidebar.classList.remove('show');
            sidebarBackdrop.classList.remove('show');
            mobileMenuToggle.setAttribute('aria-expanded', 'false');
            mobileSidebar.setAttribute('aria-hidden', 'true');
            document.documentElement.style.overflow = '';
            document.body.style.overflow = '';
        }

        mobileMenuToggle.addEventListener('click', function(e) {
            e.preventDefault();
            if (mobileSidebar.classList.contains('show')) {
                closeDrawer();
            } else {
                openDrawer();
            }
        });

        sidebarBackdrop.addEventListener('click', closeDrawer);

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && mobileSidebar.classList.contains('show')) {
                closeDrawer();
            }
        });

        mobileSidebar.querySelectorAll('.nav-item').forEach(function(item) {
            item.addEventListener('click', closeDrawer);
        });
    }
});
</script>
</body>
</html>
