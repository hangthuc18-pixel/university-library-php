<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title data-i18n="librarianTitle">Librarian Dashboard (Admin)</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 24px; background: #f7f8fa; }
    h2 { margin-top: 24px; }
    table { width: 100%; border-collapse: collapse; background: #fff; margin-top: 10px; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; font-size: 14px; }
    th { background: #1e293b; color: #fff; }
    input, select, textarea, button { padding: 6px 10px; margin: 4px 2px; }
    .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    .card-box { background: #fff; padding: 16px; border: 1px solid #ddd; border-radius: 6px; margin-bottom: 16px; }
    .danger { background: #dc2626; color: #fff; border: none; cursor: pointer; }
    .btn { background: #2563eb; color: #fff; border: none; cursor: pointer; }
  </style>
</head>
<body>
  <div class="topbar">
    <div>
      <h1 data-i18n="librarianTitle" style="margin: 0 0 6px 0;">Librarian Dashboard (Admin)</h1>
      <a href="../reader/index.php" data-i18n="toReaderView">Switch to Reader View</a>
    </div>
    <button type="button" onclick="toggleLanguage()" data-i18n="switchLangBtn">Tiếng Việt (VI)</button>
  </div>

  <!-- 1. CRUD Thẻ thư viện & Độc giả -->
  <div class="card-box">
    <h2 data-i18n="cardsSection">1. Library Cards & Readers (CRUD)</h2>
    <form id="cardForm">
      <input type="hidden" id="card_id" />
      <input type="text" id="card_code" data-i18n-placeholder="cardCodePlaceholder" placeholder="Physical Card ID (e.g. CARD003)" style="min-width: 220px;" required />      <input type="text" id="holder_code" data-i18n-placeholder="holderCodePlaceholder" placeholder="Student/Staff ID" required />
      <input type="text" id="full_name" data-i18n-placeholder="fullNamePlaceholder" placeholder="Full Name" required />
      <select id="reader_type">
        <option value="student" data-i18n="readerStudent">Student</option>
        <option value="teacher" data-i18n="readerTeacher">Teacher</option>
        <option value="other" data-i18n="readerOther">Other</option>
      </select>
      <input type="email" id="email" data-i18n-placeholder="emailPlaceholder" placeholder="Email" />
      <input type="text" id="phone" data-i18n-placeholder="phonePlaceholder" placeholder="Phone" />
      <button type="submit" class="btn" data-i18n="saveCardBtn">Save Card</button>
      <button type="button" onclick="resetCardForm()" data-i18n="clearBtn">Clear</button>
    </form>
      <div id="availableCardsHint" style="margin: 8px 0; font-size: 13px; color: #0f766e; font-weight: bold;"></div>
    <table>
      <thead>
        <tr>
          <th data-i18n="thId">ID</th>
          <th data-i18n="thCardCode">Card Code</th>
          <th data-i18n="thHolderCode">Holder ID</th>
          <th data-i18n="thName">Name</th>
          <th data-i18n="thType">Type</th>
          <th data-i18n="thStatus">Status</th>
          <th data-i18n="thActions">Actions</th>
        </tr>
      </thead>
      <tbody id="cardsTableBody"></tbody>
    </table>
  </div>

  <!-- 2. CRUD Sách -->
  <div class="card-box">
    <h2 data-i18n="booksSection">2. Books Inventory (CRUD)</h2>
    <form id="bookForm">
      <input type="hidden" id="book_id" />
      <input type="text" id="book_code" data-i18n-placeholder="bookCodePlaceholder" placeholder="Book Code" required />
      <input type="text" id="title" data-i18n-placeholder="titlePlaceholder" placeholder="Title" required />
      <input type="text" id="author" data-i18n-placeholder="authorPlaceholder" placeholder="Author" required />
      <input type="text" id="publisher" data-i18n-placeholder="publisherPlaceholder" placeholder="Publisher" />
      <input type="number" id="publish_year" data-i18n-placeholder="yearPlaceholder" placeholder="Year" style="width:90px" />
      <input type="text" id="category" data-i18n-placeholder="categoryPlaceholder" placeholder="Category" />
      <input type="text" id="isbn" data-i18n-placeholder="isbnPlaceholder" placeholder="ISBN" />
      <input type="number" id="stock_quantity" data-i18n-placeholder="stockPlaceholder" placeholder="Stock Qty" value="1" min="0" style="width:90px" required />
      <br />
      <textarea id="description" data-i18n-placeholder="descPlaceholder" placeholder="Book details / description" rows="2" style="width:60%"></textarea>
      <br />
      <button type="submit" class="btn" data-i18n="saveBookBtn">Save Book</button>
      <button type="button" onclick="resetBookForm()" data-i18n="clearBtn">Clear</button>
    </form>

    <table>
      <thead>
        <tr>
          <th data-i18n="thId">ID</th>
          <th data-i18n="thBookCode">Code</th>
          <th data-i18n="thTitle">Title</th>
          <th data-i18n="thAuthor">Author</th>
          <th data-i18n="thCategory">Category</th>
          <th data-i18n="thStock">Stock</th>
          <th data-i18n="thActions">Actions</th>
        </tr>
      </thead>
      <tbody id="booksTableBody"></tbody>
    </table>
  </div>

  <!-- 3. Quản lý hạn trả & Xử lý quá hạn -->
  <div class="card-box">
    <h2 data-i18n="loansSection">3. Loans & Due Dates Management</h2>
    <table>
      <thead>
        <tr>
          <th data-i18n="thLoanId">Loan ID</th>
          <th data-i18n="thCardCode">Card Code</th>
          <th data-i18n="thReader">Reader</th>
          <th data-i18n="thBook">Book</th>
          <th data-i18n="thQty">Qty</th>
          <th data-i18n="thDueDate">Due Date</th>
          <th data-i18n="thStatus">Status</th>
          <th data-i18n="thActions">Actions</th>
        </tr>
      </thead>
      <tbody id="loansTableBody"></tbody>
    </table>
  </div>

  <script src="../assets/js/i18n.js"></script>
  <script src="../assets/js/app.js"></script>
  <script>
    initLibrarianPage();
  </script>
</body>
</html>