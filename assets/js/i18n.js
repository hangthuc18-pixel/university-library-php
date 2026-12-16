const TRANSLATIONS = {
  en: {
    switchLangBtn: "Tiếng Việt (VI)",
    toReaderView: "Switch to Reader View",
    toLibrarianView: "Switch to Librarian View",

    // Librarian page
    librarianTitle: "Librarian Dashboard (Admin)",
    physicalCardsSection: "1. Physical Card IDs Inventory (Database)",
    newPhysicalCardPlaceholder: "Enter Physical Card ID (e.g. CARD006)",
    addPhysicalCardBtn: "Add Card ID to DB",
    physStatusAvailable: "Available (Unassigned)",
    physStatusAssigned: "Assigned to Reader",
    physStatusRevoked: "Revoked (Overdue)",

    cardsSection: "2. Register Reader & Link Physical Card (CRUD)",
    cardCodePlaceholder: "Physical Card ID (e.g. CARD003)",
    holderCodePlaceholder: "Student/Staff ID",
    fullNamePlaceholder: "Full Name",
    readerStudent: "Student",
    readerTeacher: "Teacher",
    readerOther: "Other",
    emailPlaceholder: "Email",
    phonePlaceholder: "Phone",
    saveCardBtn: "Save Card",
    clearBtn: "Clear",
    thId: "ID",
    thCardCode: "Card Code",
    thHolderCode: "Holder ID",
    thName: "Name",
    thType: "Type",
    thStatus: "Status",
    thActions: "Actions",
    editBtn: "Edit",
    deleteBtn: "Delete",

    booksSection: "3. Books Inventory (CRUD)",
    bookCodePlaceholder: "Book Code",
    titlePlaceholder: "Title",
    authorPlaceholder: "Author",
    publisherPlaceholder: "Publisher",
    yearPlaceholder: "Year",
    categoryPlaceholder: "Category",
    isbnPlaceholder: "ISBN",
    stockPlaceholder: "Stock Qty",
    descPlaceholder: "Book details / description",
    saveBookBtn: "Save Book",
    thBookCode: "Code",
    thTitle: "Title",
    thAuthor: "Author",
    thCategory: "Category",
    thStock: "Stock",

    loansSection: "4. Loans & Due Dates Management",
    thLoanId: "Loan ID",
    thReader: "Reader",
    thBook: "Book",
    thQty: "Qty",
    thDueDate: "Due Date",
    markReturnedBtn: "Mark Returned",
    markOverdueBtn: "Mark Overdue",
    deleteOverdueCardBtn: "Delete Overdue Card",
    cardDeletedText: "Card Deleted",

    // Reader page
    readerTitle: "Reader Portal",
    verifyCardSection: "1. Verify Physical Library Card",
    readerCardPlaceholder: "Enter Physical Card ID (e.g. CARD001)",
    checkCardBtn: "Check Card & Loans",
    availableBooksSection: "2. Available Books",
    addBorrowBtn: "Add to Borrow List",
    alreadyInCartBtn: "In Borrow List",
    alreadyBorrowedBtn: "Currently Borrowed",
    outOfStockBtn: "Out of Stock",
    borrowListSection: "3. Borrow List & Due Dates",
    returnDateLabel: "Select Return Date:",
    checkoutBtn: "Confirm Borrow",
    removeBtn: "Remove",

    // Messages
    cardNotFound: "Physical card ID does not match any registered reader.",
    cardMatched: "Matched Card: {card} | Reader: {name} ({type}) | ID: {holder} | Status: {status}",
    selectReturnDateAlert: "Please select a valid return date (from today onwards).",
    confirmDeletePhysicalCard: "Delete this physical card ID from database?",
    confirmDeleteCard: "Delete this card record?",
    confirmRevokeCard: "Overdue! Delete card record matching physical card ID \"{card}\"?",
    confirmDeleteBook: "Delete this book?",
    confirmDeleteLoan: "Delete this loan record?"
  },

  vi: {
    switchLangBtn: "English (EN)",
    toReaderView: "Chuyển sang giao diện Độc giả",
    toLibrarianView: "Chuyển sang giao diện Thủ thư",

    // Librarian page
    librarianTitle: "Trang quản lý Thủ thư (Admin)",
    physicalCardsSection: "1. Kho ID Thẻ thư viện vật lý (CSDL)",
    newPhysicalCardPlaceholder: "Nhập ID thẻ vật lý (VD: CARD006)",
    addPhysicalCardBtn: "Thêm ID thẻ vào CSDL",
    physStatusAvailable: "Trống (Chưa cấp)",
    physStatusAssigned: "Đã cấp cho độc giả",
    physStatusRevoked: "Đã thu hồi / khóa",

    cardsSection: "2. Đăng ký Thông tin Độc giả & Liên kết ID Thẻ",
    cardCodePlaceholder: "Nhập ID thẻ vật lý có sẵn (VD: CARD003)",
    holderCodePlaceholder: "Mã SV / Mã GV",
    fullNamePlaceholder: "Họ và tên",
    readerStudent: "Sinh viên",
    readerTeacher: "Giảng viên",
    readerOther: "Khác",
    emailPlaceholder: "Email",
    phonePlaceholder: "Số điện thoại",
    saveCardBtn: "Đăng ký / Lưu thẻ",
    clearBtn: "Làm mới",
    thId: "ID",
    thCardCode: "Mã thẻ",
    thHolderCode: "Mã định danh",
    thName: "Họ tên",
    thType: "Loại độc giả",
    thStatus: "Trạng thái",
    thActions: "Thao tác",
    editBtn: "Sửa",
    deleteBtn: "Xóa",

    booksSection: "3. Quản lý Kho sách (CRUD)",
    bookCodePlaceholder: "Mã sách",
    titlePlaceholder: "Tên sách",
    authorPlaceholder: "Tác giả",
    publisherPlaceholder: "Nhà xuất bản",
    yearPlaceholder: "Năm XB",
    categoryPlaceholder: "Thể loại",
    isbnPlaceholder: "ISBN",
    stockPlaceholder: "Số lượng",
    descPlaceholder: "Mô tả / thông tin chi tiết sách",
    saveBookBtn: "Lưu sách",
    thBookCode: "Mã sách",
    thTitle: "Tên sách",
    thAuthor: "Tác giả",
    thCategory: "Thể loại",
    thStock: "Tồn kho",

    loansSection: "4. Quản lý Mượn trả & Hạn trả sách",
    thLoanId: "Mã mượn",
    thReader: "Độc giả",
    thBook: "Sách",
    thQty: "Số lượng",
    thDueDate: "Hạn trả",
    markReturnedBtn: "Đánh dấu đã trả",
    markOverdueBtn: "Đánh dấu quá hạn",
    deleteOverdueCardBtn: "Xóa thẻ quá hạn",
    cardDeletedText: "Đã xóa thông tin thẻ",

    // Reader page
    readerTitle: "Cổng thông tin Độc giả",
    verifyCardSection: "1. Kiểm tra & đối chiếu Mã thẻ vật lý",
    readerCardPlaceholder: "Nhập mã thẻ vật lý (VD: CARD001)",
    checkCardBtn: "Kiểm tra thẻ & phiếu mượn",
    availableBooksSection: "2. Danh sách sách hiện có",
    addBorrowBtn: "Thêm vào danh sách mượn",
    alreadyInCartBtn: "Đã thêm vào danh sách",
    alreadyBorrowedBtn: "Đang mượn",
    outOfStockBtn: "Hết sách",
    borrowListSection: "3. Danh sách mượn & Hạn trả sách",
    returnDateLabel: "Chọn ngày trả sách:",
    checkoutBtn: "Xác nhận mượn",
    removeBtn: "Xóa",

    // Messages
    cardNotFound: "Mã thẻ vật lý không khớp với bất kỳ độc giả nào đã đăng ký.",
    cardMatched: "Khớp thẻ: {card} | Độc giả: {name} ({type}) | Mã: {holder} | Trạng thái: {status}",
    selectReturnDateAlert: "Vui lòng chọn ngày trả hợp lệ (từ hôm nay trở đi).",
    confirmDeletePhysicalCard: "Bạn có chắc muốn xóa ID thẻ vật lý này khỏi CSDL?",
    confirmDeleteCard: "Bạn có chắc muốn xóa thông tin đăng ký thẻ này?",
    confirmRevokeCard: "Quá hạn trả sách! Xóa thông tin thẻ trùng mã thẻ vật lý \"{card}\"?",
    confirmDeleteBook: "Bạn có chắc muốn xóa sách này?",
    confirmDeleteLoan: "Xóa vĩnh viễn phiếu mượn này khỏi danh sách?"
  }
};

function getLang() {
  return localStorage.getItem("lib_lang") || "en";
}

function t(key, vars = {}) {
  const lang = getLang();
  let text = (TRANSLATIONS[lang] && TRANSLATIONS[lang][key]) || TRANSLATIONS.en[key] || key;
  Object.keys(vars).forEach(k => {
    text = text.replace(`{${k}}`, vars[k]);
  });
  return text;
}

function applyTranslations() {
  document.querySelectorAll("[data-i18n]").forEach(el => {
    el.textContent = t(el.getAttribute("data-i18n"));
  });
  document.querySelectorAll("[data-i18n-placeholder]").forEach(el => {
    el.placeholder = t(el.getAttribute("data-i18n-placeholder"));
  });
}

function toggleLanguage() {
  const nextLang = getLang() === "en" ? "vi" : "en";
  localStorage.setItem("lib_lang", nextLang);
  applyTranslations();
  if (typeof refreshCurrentView === "function") {
    refreshCurrentView();
  }
}
