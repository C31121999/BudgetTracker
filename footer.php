            </main>
            <footer class="app-footer">
                <span><?php echo e(APP_NAME); ?> · <?php echo e(APP_TAGLINE); ?></span>
                <span>Currency: <a href="settings.php"><strong><?php echo e($user['currency'] ?? 'USD'); ?></strong></a></span>
            </footer>
        </div>
    </div>
</body>
</html>
