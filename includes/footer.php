            </div>
        </section>
    </div>
    <footer class="main-footer text-sm">
        <strong><?= e(APP_NAME) ?></strong> · <?= e(APP_ORG) ?>
    </footer>
</div>
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2.0/dist/js/adminlte.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/<?= e($scriptFile) ?>?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/' . $scriptFile) ?>"></script>
</body>
</html>
