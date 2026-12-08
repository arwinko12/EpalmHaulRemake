<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
Auth::requireRole(['admin']);
$stored = (new AdminRepository())->settings();
$settings = $stored['settings'];
$grades = [];
foreach ($stored['grades'] as $grade) {
    $grades[$grade['grade_class']] = $grade;
}
$value = static function (string $key) use ($settings): string {
    return (string) ($settings[$key]['setting_value'] ?? '');
};
$pageTitle = 'Rates';
$activeMenu = 'settings';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header">These values are read from the database and used when a scale ticket is computed. Enter the rates KPII actually uses.</div>
    <form class="card-body" id="settings-form">
        <div class="form-row">
            <div class="form-group col-md-4">
                <label>Harvest cycle (days)</label>
                <input name="harvest_cycle_days" class="form-control" required value="<?= e($value('harvest_cycle_days')) ?>">
            </div>
            <div class="form-group col-md-4">
                <label>Loyalty bonus (pesos per ticket)</label>
                <input name="loyalty_bonus" class="form-control" required value="<?= e($value('loyalty_bonus')) ?>">
            </div>
            <div class="form-group col-md-4">
                <label>Haulage rate (pesos per ton per km)</label>
                <input name="haulage_rate_per_ton_per_km" class="form-control" required value="<?= e($value('haulage_rate_per_ton_per_km')) ?>">
            </div>
        </div>
        <h5>FFB price and quality bonus by grade</h5>
        <?php foreach (['A', 'B', 'C'] as $grade) : ?>
        <div class="form-row">
            <div class="form-group col-md-2"><label>Grade</label><input class="form-control" value="<?= e($grade) ?>" readonly></div>
            <div class="form-group col-md-5">
                <label>Price per kilogram</label>
                <input name="price_<?= e($grade) ?>" class="form-control" required value="<?= e((string) ($grades[$grade]['price_per_kg'] ?? '')) ?>">
            </div>
            <div class="form-group col-md-5">
                <label>Quality bonus (pesos)</label>
                <input name="bonus_<?= e($grade) ?>" class="form-control" required value="<?= e((string) ($grades[$grade]['quality_bonus'] ?? '')) ?>">
            </div>
        </div>
        <?php endforeach; ?>
        <button class="btn btn-primary" type="submit">Save rates</button>
    </form>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
