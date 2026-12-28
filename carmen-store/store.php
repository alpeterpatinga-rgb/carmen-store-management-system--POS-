<?php
require __DIR__ . '/includes/app.php';
try { $u = require_login(); }
catch (PDOException $ex) { http_response_code(500); exit('Cannot reach the database. Check includes/config.php and import database/schema.sql.'); }
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#243b63">
  <title>POS · <?= e(setting("store_name", "Carmen Store")) ?></title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <div class="app-shell role-<?= $u["role"] === "Administrator" ? "admin" : "cashier" ?>">
    <aside class="sidebar" id="sidebar">
      <div class="brand">
        <img class="brand-mark" src="assets/store-logo.png" alt="">
        <div><strong>Carmen Store</strong><small>Management System</small></div>
      </div>
      <div class="side-label">MAIN MENU</div>
      <nav class="nav-menu" aria-label="Main navigation">
        <button class="nav-link active" data-page="dashboard"><span class="nav-icon">▦</span>Dashboard</button>
        <button class="nav-link" data-page="pos"><span class="nav-icon">▣</span>POS / Cashier</button>
        <button class="nav-link" data-page="inventory"><span class="nav-icon">▤</span>Inventory & Products</button>
        <button class="nav-link" data-page="credit"><span class="nav-icon">◷</span>Customer Credit <span class="nav-tag">Utang</span></button>
        <button class="nav-link" data-page="history"><span class="nav-icon">▧</span>Sales History & Reports</button>
        <button class="nav-link" data-page="profile"><span class="nav-icon">♙</span>My Profile</button>
      </nav>
      <div class="sidebar-bottom">
        <div class="store-status"><span class="status-dot"></span><div><b>Store is open</b><small>Saved to the server</small></div></div>
        <div class="sidebar-foot">Carmen Store · v1.0</div>
      </div>
    </aside>

    <main class="main-area">
      <header class="topbar">
        <button class="mobile-menu" id="menuToggle" aria-label="Toggle navigation">☰</button>
        <div class="topbar-title"><span class="eyebrow">STORE WORKSPACE</span><strong id="pageHeading">Dashboard</strong></div>
        <div class="topbar-tools">
          <label class="global-search"><span>⌕</span><input id="globalSearch" type="search" placeholder="Search products, customers..." aria-label="Search"></label>
          <div class="date-chip" id="dateTime">Loading date...</div>
          <button class="user-chip" id="headerProfile" type="button"><span class="avatar" id="headerAvatar">A</span><span><b id="headerUserName">Store Admin</b><small id="headerUserRole">Administrator</small></span></button>
          <?php if ($u["role"] === "Administrator"): ?><a class="btn btn-primary btn-small" href="admin/">Admin panel</a><?php endif; ?>
          <a class="btn btn-light btn-small header-logout" href="logout.php">Log out</a>
        </div>
      </header>

      <div class="content-wrap">
        <section class="page active" id="page-dashboard">
          <div class="page-intro"><div><span class="eyebrow">STORE OVERVIEW</span><h1>Good day, Admin 👋</h1><p>Here’s what is happening in your store today.</p></div><button class="btn btn-primary" data-go="pos">＋ New Sale</button></div>
          <div class="kpi-grid">
            <article class="kpi-card"><div class="kpi-top"><span>Today's Total Sales</span><span class="kpi-icon green">₱</span></div><strong id="kpiSales">₱0.00</strong><small class="muted">Cash sales collected today</small></article>
            <article class="kpi-card"><div class="kpi-top"><span>Transactions Today</span><span class="kpi-icon blue">▤</span></div><strong id="kpiTransactions">0</strong><small class="muted">Completed transactions</small></article>
            <article class="kpi-card"><div class="kpi-top"><span>Low Stock Items</span><span class="kpi-icon amber">!</span></div><strong id="kpiLowStock">0</strong><small class="muted">Items need attention</small></article>
            <article class="kpi-card"><div class="kpi-top"><span>Unpaid Customer Credit</span><span class="kpi-icon rose">◷</span></div><strong id="kpiCredit">₱0.00</strong><small class="muted">Outstanding utang balance</small></article>
          </div>
          <div class="dashboard-grid">
            <article class="panel"><div class="panel-head"><div><h2>Recent Transactions</h2><p>Latest completed sales</p></div><button class="text-btn" data-go="history">View all →</button></div><div class="table-wrap"><table><thead><tr><th>Receipt ID</th><th>Time</th><th>Payment</th><th class="right">Amount</th></tr></thead><tbody id="recentTransactions"></tbody></table></div></article>
            <article class="panel"><div class="panel-head"><div><h2>Low Stock Alerts</h2><p>Restock these items soon</p></div><span class="soft-badge amber" id="lowStockBadge">0 items</span></div><div class="alert-list" id="lowStockList"></div></article>
          </div>
        </section>

        <section class="page" id="page-pos">
          <div class="page-intro"><div><span class="eyebrow">CHECKOUT TERMINAL</span><h1>POS / Cashier</h1><p>Tap a product to add it to the current order.</p></div><span class="soft-badge green">● Ready for checkout</span></div>
          <div class="pos-layout">
            <div class="panel product-panel">
              <div class="pos-search-row"><label class="search-box"><span>⌕</span><input id="productSearch" type="search" placeholder="Search item or scan barcode..."></label><span class="result-count" id="productCount">0 products</span></div>
              <div class="category-pills" id="categoryPills">
                <button class="pill active" data-category="All">All</button><button class="pill" data-category="Beverages">Beverages</button><button class="pill" data-category="Canned Goods">Canned Goods</button><button class="pill" data-category="Snacks">Snacks</button><button class="pill" data-category="Toiletries">Toiletries</button><button class="pill" data-category="Rice/Grains">Rice/Grains</button>
              </div>
              <div class="product-grid" id="posProducts"></div>
            </div>
            <aside class="panel cart-panel">
              <div class="cart-heading"><div><h2>Current Order</h2><p id="cartItemCount">0 items</p></div><button class="icon-btn" id="clearCart" title="Clear cart">⌫</button></div>
              <div class="cart-items" id="cartItems"><div class="empty-state"><div class="empty-icon">🛒</div><b>Your cart is empty</b><span>Select products to begin.</span></div></div>
              <div class="cart-summary">
                <div class="summary-line"><span>Subtotal</span><b id="cartSubtotal">₱0.00</b></div>
                <div class="summary-line discount-line"><label for="discountInput">Discount (₱)</label><input id="discountInput" type="number" min="0" step="0.01" value="0"></div>
                <div class="summary-line total-line"><span>Grand Total</span><strong id="cartTotal">₱0.00</strong></div>
                <div class="payment-section"><span class="field-label">PAYMENT METHOD</span><div class="payment-toggle"><button class="payment-option active" data-payment="Cash">₱ Cash</button><button class="payment-option" data-payment="Credit">◷ Store Credit</button></div>
                  <div id="cashFields"><label class="field-label" for="cashTendered">Cash Tendered</label><input class="form-control cash-input" type="number" id="cashTendered" min="0" step="0.01" placeholder="Enter amount received"><div class="quick-amounts"><button data-cash="exact">Exact</button><button data-cash="100">₱100</button><button data-cash="500">₱500</button><button data-cash="1000">₱1,000</button></div><div class="change-row"><span>Change</span><strong id="changeDue">₱0.00</strong></div></div>
                  <div id="creditFields" class="hidden"><label class="field-label" for="creditCustomer">Select Customer</label><div class="inline-select"><select class="form-control" id="creditCustomer"></select><button class="btn btn-light btn-small" id="quickAddCustomer">＋ Add</button></div></div>
                </div>
                <button class="btn btn-success checkout-btn" id="completeSale">Complete Sale & Print Receipt <span>→</span></button>
                <p class="secure-note">✓ Stock updates automatically after checkout</p>
              </div>
            </aside>
          </div>
        </section>

        <section class="page" id="page-inventory">
          <div class="page-intro"><div><span class="eyebrow">STOCK CONTROL</span><h1>Inventory & Products</h1><p>Manage product details, prices, and available stock.</p></div><div class="button-group"><button class="btn btn-light" id="printInventory">▤ Print Stock Report</button><button class="btn btn-primary admin-only" id="addProductBtn">＋ Add New Product</button></div></div>
          <div class="panel">
            <div class="toolbar"><label class="search-box"><span>⌕</span><input id="inventorySearch" type="search" placeholder="Search product name or ID..."></label><select class="form-control filter-select" id="stockFilter"><option value="All">All stock status</option><option>In Stock</option><option>Low Stock</option><option>Out of Stock</option></select><span class="result-count" id="inventoryCount"></span></div>
            <div class="table-wrap"><table><thead><tr><th>Product ID</th><th>Item Name</th><th>Category</th><th>Cost Price</th><th>Selling Price</th><th>Current Stock</th><th>Status</th><th>Actions</th></tr></thead><tbody id="inventoryRows"></tbody></table></div>
          </div>
        </section>

        <section class="page" id="page-credit">
          <div class="page-intro"><div><span class="eyebrow">CUSTOMER ACCOUNTS</span><h1>Customer Credit (Utang)</h1><p>Track unpaid purchases and record customer payments.</p></div><button class="btn btn-primary" id="addCustomerBtn">＋ Add Customer</button></div>
          <div class="kpi-grid credit-kpis"><article class="kpi-card"><div class="kpi-top"><span>Total Outstanding</span><span class="kpi-icon amber">₱</span></div><strong id="creditTotal">₱0.00</strong><small class="muted">All customer balances</small></article><article class="kpi-card"><div class="kpi-top"><span>Customers with Balance</span><span class="kpi-icon blue">♙</span></div><strong id="creditCustomers">0</strong><small class="muted">Accounts with unpaid credit</small></article></div>
          <div class="panel"><div class="toolbar"><label class="search-box"><span>⌕</span><input id="customerSearch" type="search" placeholder="Search customer..."></label><span class="result-count" id="customerCount"></span></div><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Contact</th><th>Outstanding Balance</th><th>Last Transaction</th><th>Status</th><th>Actions</th></tr></thead><tbody id="customerRows"></tbody></table></div></div>
        </section>

        <section class="page" id="page-history">
          <div class="page-intro"><div><span class="eyebrow">BUSINESS RECORDS</span><h1>Sales History & Reports</h1><p>Review transactions, income, and product performance.</p></div><div class="button-group"><button class="btn btn-light" id="printReport">▤ Print Report</button><button class="btn btn-primary" id="exportCsv">↓ Export CSV</button></div></div>
          <div class="kpi-grid report-kpis"><article class="kpi-card"><div class="kpi-top"><span>Income in Period</span><span class="kpi-icon green">₱</span></div><strong id="reportSales">₱0.00</strong><small class="muted">Based on current filters</small></article><article class="kpi-card"><div class="kpi-top"><span>Transactions</span><span class="kpi-icon blue">▤</span></div><strong id="reportCount">0</strong><small class="muted">Matching records</small></article></div>
          <div class="panel"><div class="toolbar filters-toolbar"><div class="filter-pair"><label>Income period <select class="form-control" id="incomePeriod"><option value="custom">Custom dates</option><option value="day">Today</option><option value="week">This week</option><option value="month">This month</option><option value="year">This year</option></select></label><label>From <input class="form-control" type="date" id="dateFrom"></label><label>To <input class="form-control" type="date" id="dateTo"></label><label>Payment <select class="form-control" id="paymentFilter"><option value="All">All methods</option><option>Cash</option><option>Credit</option></select></label><label>Products <select class="form-control" id="productSalesFilter"><option value="best">Best-selling</option><option value="least">Least-selling</option></select></label></div><button class="btn btn-light btn-small" id="resetFilters">Reset filters</button></div><div class="table-wrap"><table><thead><tr><th>Receipt ID</th><th>Date & Time</th><th>Cashier</th><th>Payment Method</th><th>Customer</th><th class="right">Total</th><th>Action</th></tr></thead><tbody id="historyRows"></tbody></table></div></div>
          <div class="panel report-products-panel"><div class="panel-head"><div><h2 id="productSalesHeading">Best-selling products</h2><p>Ranked by quantity sold in the selected period.</p></div></div><div class="table-wrap"><table><thead><tr><th>Product</th><th>Quantity Sold</th></tr></thead><tbody id="productSalesRows"></tbody></table></div></div>
        </section>

        <section class="page" id="page-profile">
          <div class="page-intro"><div><span class="eyebrow">ACCOUNT SETTINGS</span><h1>My Profile</h1><p>View and update your account information.</p></div><span class="soft-badge green">● Account Active</span></div>
          <div class="profile-layout">
            <article class="panel profile-summary"><div class="profile-avatar" id="profileAvatar">A</div><h2 id="profileDisplayName">Store Admin</h2><p id="profileDisplayEmail" class="muted">admin@carmenstore.local</p><span class="soft-badge blue" id="profileRoleBadge">Administrator</span><div class="profile-summary-line"><span>Username</span><b id="profileDisplayUsername">admin</b></div><div class="profile-summary-line"><span>Member since</span><b id="profileCreatedAt">Today</b></div></article>
            <article class="panel profile-edit-panel"><div class="panel-head"><div><h2>Personal Information</h2><p>Edit your name, email, or password.</p></div></div><form id="profileForm" class="profile-form"><div class="profile-form-grid"><div class="form-field"><label for="profileName">Full name</label><input id="profileName" required></div><div class="form-field"><label for="profileUsername">Username</label><input id="profileUsername" disabled></div><div class="form-field full"><label for="profileEmail">Email address</label><input id="profileEmail" type="email" required></div><div class="form-field"><label for="profileNewPassword">New password (optional)</label><input id="profileNewPassword" type="password" minlength="6" placeholder="Leave blank to keep current"></div><div class="form-field"><label for="profileConfirmPassword">Confirm new password</label><input id="profileConfirmPassword" type="password" placeholder="Re-enter new password"></div></div><p class="auth-message" id="profileMessage"></p><div class="profile-save-row"><button class="btn btn-primary" type="submit">Save Changes</button></div></form></article>
          </div>
        </section>
      </div>
    </main>
  </div>

  <div class="modal-backdrop hidden" id="formModal"><div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle"><div class="modal-head"><div><span class="eyebrow">CARMEN STORE</span><h2 id="modalTitle">Add Product</h2></div><button class="icon-btn" data-close="formModal">✕</button></div><form id="dataForm"><div id="formFields" class="form-grid"></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close="formModal">Cancel</button><button type="submit" class="btn btn-primary" id="formSubmit">Save</button></div></form></div></div>
  <div class="modal-backdrop hidden" id="detailModal"><div class="modal modal-wide" role="dialog" aria-modal="true"><div class="modal-head"><div><span class="eyebrow">ACCOUNT DETAILS</span><h2 id="detailTitle">Customer Details</h2></div><button class="icon-btn" data-close="detailModal">✕</button></div><div id="detailContent"></div></div></div>
  <div class="modal-backdrop hidden" id="receiptModal"><div class="modal receipt-modal" role="dialog" aria-modal="true"><div class="receipt-actions no-print"><span class="soft-badge green">Sale completed</span><button class="icon-btn" data-close="receiptModal">✕</button></div><div id="receiptContent" class="receipt-paper"></div><div class="modal-actions no-print"><button class="btn btn-light" data-close="receiptModal">Close</button><button class="btn btn-primary" id="printReceipt">Print Receipt</button></div></div></div>
  <div class="toast" id="toast" role="status"></div>
  <script>window.CARMEN = <?= json_encode(["user" => js_user($u), "csrf" => csrf()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
  <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
</body>
</html>