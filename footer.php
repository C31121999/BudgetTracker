            </main>
            <footer class="app-footer">
                <span><?php echo e(APP_NAME); ?> · <?php echo e(APP_TAGLINE); ?></span>
                <span>Currency: <strong><?php echo e($user['currency'] ?? 'USD'); ?></strong></span>
            </footer>
        </div>
    </div>
</body>
</html>
