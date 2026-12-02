</main>
<footer class="text-center col-md-9 ms-sm-auto col-lg-10 px-md-5 pb-3 text-muted">
    &copy; DevCarl CMS 2024-<?php echo date('Y'); ?> - All rights reserved
</footer>
<?php DevCarl\Common\Core\Extensions\Hooks::dispatch('admin.footer', $adminContext); ?>
</body>
</html>