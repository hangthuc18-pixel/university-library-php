<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title data-i18n="readerTitle">Reader Portal</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 24px; background: #f7f8fa; }
    table { width: 100%; border-collapse: collapse; background: #fff; margin-top: 10px; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; font-size: 14px; }
    th { background: #0f766e; color: #fff; }
    input, button { padding: 6px 10px; margin: 4px 2px; }
    .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    .card-box { background: #fff; padding: 16px; border: 1px solid #ddd; border-radius: 6px; margin-bottom: 16px; }
    .btn { background: #0f766e; color: #fff; border: none; cursor: pointer; }
    .btn:disabled { background: #94a3b8; cursor: not-allowed; }
    .danger { background: #dc2626; color: #fff; border: none; cursor: pointer; }
    .checkout-bar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
  </style>
</head>
<body>
  <div class="topbar">
    <div>
      <h1 data-i18n="readerTitle" style="margin: 0 0 6px 0;">Reader Portal</h1>
      <a href="../librarian/index.php" data-i18n="toLibrarianView">Switch to Librarian View</a>
    </div>
    <button type="button" onclick="toggleLanguage()" data-i18n="switchLangBtn">Tiếng Việt (VI)</button>
  </div>

  <div class="card-box">
    <h2 data-i18n="verifyCardSection">1. Verify Physical Library Card</h2>
    <input type="text" id="reader_card_code" data-i18n-placeholder="readerCardPlaceholder" placeholder="Enter Physical Card ID (e.g. CARD001)" value="CARD001" />
    <button type="button" class="btn" onclick="verifyReaderCard()" data-i18n="checkCardBtn">Check Card & Loans</button>
    <div id="readerInfo" style="margin-top: 10px; font-weight: bold;"></div>
  </div>

  <div class="card-box">
    <h2 data-i18n="availableBooksSection">2. Available Books</h2>
    <table>
      <thead>
        <tr>
          <th data-i18n="thBookCode">Code</th>
          <th data-i18n="thTitle">Title</th>
          <th data-i18n="thAuthor">Author</th>
          <th data-i18n="thCategory">Category</th>
          <th data-i18n="thStock">Stock</th>
          <th data-i18n="thActions">Action</th>
        </tr>
      </thead>
      <tbody id="readerBooksBody"></tbody>
    </table>
  </div>

  <div class="card-box">
    <h2 data-i18n="borrowListSection">3. Borrow List & Due Dates</h2>
    <div class="checkout-bar">
      <label for="loan_days" data-i18n="loanDurationLabel"><strong>Borrow Duration (days):</strong></label>
      <input type="number" id="loan_days" value="7" min="1" max="90" style="width: 75px;" />
      <button type="button" class="btn" onclick="checkoutBorrowList()" data-i18n="checkoutBtn">Confirm Borrow</button>
    </div>
    <table>
      <thead>
        <tr>
          <th data-i18n="thId">ID</th>
          <th data-i18n="thBook">Book</th>
          <th data-i18n="thQty">Qty</th>
          <th data-i18n="thDueDate">Due Date</th>
          <th data-i18n="thStatus">Status</th>
          <th data-i18n="thActions">Actions</th>
        </tr>
      </thead>
      <tbody id="readerLoansBody"></tbody>
    </table>
  </div>

  <script src="../assets/js/i18n.js"></script>
  <script src="../assets/js/app.js"></script>
  <script>
    initReaderPage();
  </script>
</body>
</html>
