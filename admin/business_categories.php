<?php
// admin/business_categories.php - Manage business categories
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Handle AJAX updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_category') {
        $id = intval($_POST['id']);
        $tax_multiplier = floatval($_POST['tax_multiplier']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $pdo->prepare("UPDATE business_categories SET tax_multiplier = ?, is_active = ? WHERE id = ?");
        $result = $stmt->execute([$tax_multiplier, $is_active, $id]);
        echo json_encode(['success' => $result]);
        exit;
    }
    
    if ($action === 'add_category') {
        $category_name = trim($_POST['category_name']);
        $tax_multiplier = floatval($_POST['tax_multiplier']);
        $description = trim($_POST['description']);
        $sort_order = intval($_POST['sort_order']);
        
        $stmt = $pdo->prepare("INSERT INTO business_categories (category_name, tax_multiplier, description, sort_order) VALUES (?, ?, ?, ?)");
        $result = $stmt->execute([$category_name, $tax_multiplier, $description, $sort_order]);
        echo json_encode(['success' => $result]);
        exit;
    }
}

$categories = $pdo->query("SELECT * FROM business_categories ORDER BY sort_order")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Business Categories - GovPay Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; padding: 20px; }
        .container { max-width: 1000px; margin: 0 auto; }
        .header { background: #0f9d58; color: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
        .card { background: white; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 20px; overflow: hidden; }
        .card-header { background: #1a1a2e; color: white; padding: 15px 20px; font-weight: bold; }
        .card-body { padding: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f5f5f5; }
        .btn { padding: 8px 15px; border: none; border-radius: 5px; cursor: pointer; }
        .btn-primary { background: #0f9d58; color: white; }
        .btn-secondary { background: #607d8b; color: white; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input, textarea, select { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 5px; }
        .flex-row { display: flex; gap: 10px; }
        .flex-1 { flex: 1; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🏢 Business Categories</h1>
            <p>Manage business size categories and tax multipliers</p>
        </div>
        
        <div class="card">
            <div class="card-header">📊 Category List</div>
            <div class="card-body">
                <table>
                    <thead>
                        <tr><th>Category</th><th>Description</th><th>Tax Multiplier</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cat['category_name']); ?></td>
                            <td><?php echo htmlspecialchars($cat['description']); ?></td>
                            <td>
                                <input type="number" id="multiplier_<?php echo $cat['id']; ?>" 
                                       value="<?php echo $cat['tax_multiplier']; ?>" step="0.1" style="width: 80px;">
                            </td>
                            <td>
                                <input type="checkbox" id="active_<?php echo $cat['id']; ?>" 
                                       <?php echo $cat['is_active'] ? 'checked' : ''; ?>>
                            </td>
                            <td>
                                <button class="btn btn-primary btn-sm" onclick="updateCategory(<?php echo $cat['id']; ?>)">Save</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">➕ Add New Category</div>
            <div class="card-body">
                <form id="addCategoryForm">
                    <div class="flex-row">
                        <div class="flex-1">
                            <div class="form-group">
                                <label>Category Name</label>
                                <input type="text" name="category_name" required placeholder="e.g., Micro, Small, Medium">
                            </div>
                        </div>
                        <div class="flex-1">
                            <div class="form-group">
                                <label>Tax Multiplier</label>
                                <input type="number" name="tax_multiplier" step="0.1" value="1.0" required>
                            </div>
                        </div>
                        <div class="flex-1">
                            <div class="form-group">
                                <label>Sort Order</label>
                                <input type="number" name="sort_order" value="0">
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="2" placeholder="Category description..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Add Category</button>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        function updateCategory(id) {
            const multiplier = document.getElementById(`multiplier_${id}`).value;
            const isActive = document.getElementById(`active_${id}`).checked ? 1 : 0;
            
            fetch('business_categories.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: `action=update_category&id=${id}&tax_multiplier=${multiplier}&is_active=${isActive}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) alert('Category updated successfully');
                else alert('Update failed');
            });
        }
        
        document.getElementById('addCategoryForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'add_category');
            
            fetch('business_categories.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Category added successfully');
                    location.reload();
                } else {
                    alert('Failed to add category');
                }
            });
        });
    </script>
</body>
</html>