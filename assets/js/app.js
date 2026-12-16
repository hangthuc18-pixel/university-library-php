const API_BASE = "../api";
let currentRoleView = null;
let cardsCache = [];
let booksCache = [];
let readerLoansCache = [];

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

function formatLocalYMD(dateObj) {
  const y = dateObj.getFullYear();
  const m = String(dateObj.getMonth() + 1).padStart(2, "0");
  const d = String(dateObj.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
}

function initDefaultDueDate() {
  const dueInput = document.getElementById("due_date");
  if (!dueInput) return;

  const today = new Date();
  const todayStr = formatLocalYMD(today);
  dueInput.min = todayStr;

  if (!dueInput.value) {
    const defaultReturn = new Date();
    defaultReturn.setDate(today.getDate() + 7);
    dueInput.value = formatLocalYMD(defaultReturn);
  }
}

async function apiRequest(endpoint, method = "GET", data = null) {
  try {
    const options = {
      method,
      headers: { "Content-Type": "application/json" }
    };
    if (data !== null && data !== undefined) {
      options.body = JSON.stringify(data);
    }

    const res = await fetch(`${API_BASE}/${endpoint}`, options);
    const rawText = await res.text();
    let parsed = {};

    if (rawText) {
      try {
        parsed = JSON.parse(rawText);
      } catch {
        return {
          success: false,
          message: `Invalid JSON response (HTTP ${res.status})`
        };
      }
    }

    if (!res.ok) {
      return {
        success: false,
        message: parsed.message || `HTTP Error ${res.status}`,
        data: parsed.data
      };
    }

    return parsed;
  } catch (err) {
    return {
      success: false,
      message: err && err.message ? err.message : "Network error"
    };
  }
}

function refreshCurrentView() {
  if (currentRoleView === "librarian") {
    loadPhysicalCards();
    loadCards();
    loadBooks();
    loadAllLoans();
  } else if (currentRoleView === "reader") {
    verifyReaderCard();
  }
}

/* ================= LIBRARIAN ================= */
function initLibrarianPage() {
  currentRoleView = "librarian";
  applyTranslations();
  loadPhysicalCards();
  loadCards();
  loadBooks();
  loadAllLoans();

  // 1. Form thêm ID thẻ vật lý vào CSDL
  const physicalCardForm = document.getElementById("physicalCardForm");
  if (physicalCardForm) {
    physicalCardForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const inputEl = document.getElementById("new_physical_card_code");
      const cardCode = inputEl.value.trim();
      if (!cardCode) return;

      const res = await apiRequest("physical_cards.php", "POST", { card_code: cardCode });
      if (!res.success) {
        alert(res.message || "Không thể thêm ID thẻ vật lý!");
        inputEl.focus();
        inputEl.select();
        return;
      }

      if (res.message) alert(res.message);
      physicalCardForm.reset();
      loadPhysicalCards();
    });
  }

  // 2. Form đăng ký thông tin độc giả gắn với ID thẻ vật lý có sẵn
  const cardForm = document.getElementById("cardForm");
  if (cardForm) {
    cardForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const id = document.getElementById("card_id").value.trim();
      const cardCodeInput = document.getElementById("card_code");
      const payload = {
        ...(id ? { id: Number(id) } : {}),
        card_code: cardCodeInput.value.trim(),
        holder_code: document.getElementById("holder_code").value.trim(),
        full_name: document.getElementById("full_name").value.trim(),
        reader_type: document.getElementById("reader_type").value,
        email: document.getElementById("email").value.trim(),
        phone: document.getElementById("phone").value.trim(),
        status: "active"
      };

      const res = await apiRequest("cards.php", id ? "PUT" : "POST", payload);
      if (!res.success) {
        alert(res.message || "Sai ID thẻ vật lý, vui lòng kiểm tra lại!");
        if (cardCodeInput) {
          cardCodeInput.focus();
          cardCodeInput.select();
        }
        return;
      }
      if (res.message) alert(res.message);
      resetCardForm();
      loadCards();
      loadPhysicalCards();
    });
  }

  // 3. Form quản lý kho sách
  const bookForm = document.getElementById("bookForm");
  if (bookForm) {
    bookForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const id = document.getElementById("book_id").value.trim();
      const rawStock = parseInt(document.getElementById("stock_quantity").value, 10);
      const payload = {
        ...(id ? { id: Number(id) } : {}),
        book_code: document.getElementById("book_code").value.trim(),
        title: document.getElementById("title").value.trim(),
        author: document.getElementById("author").value.trim(),
        publisher: document.getElementById("publisher").value.trim(),
        publish_year: document.getElementById("publish_year").value.trim(),
        category: document.getElementById("category").value.trim(),
        isbn: document.getElementById("isbn").value.trim(),
        stock_quantity: Number.isNaN(rawStock) ? 0 : Math.max(0, rawStock),
        description: document.getElementById("description").value.trim()
      };

      const res = await apiRequest("books.php", id ? "PUT" : "POST", payload);
      if (!res.success) {
        alert(res.message || "Failed to save book");
        return;
      }
      resetBookForm();
      loadBooks();
    });
  }
}

async function loadPhysicalCards() {
  const tbody = document.getElementById("physicalCardsTableBody");
  if (!tbody) return;

  const res = await apiRequest("physical_cards.php");
  const rows = Array.isArray(res.data) ? res.data : [];

  tbody.innerHTML = rows.map(pc => {
    let statusBadge = `<span class="badge-ok">${escapeHtml(t("physStatusAvailable"))}</span>`;
    if (pc.status === "assigned") {
      const holderLabel = pc.holder_name ? ` (${escapeHtml(pc.holder_name)})` : "";
      statusBadge = `<span class="badge-used">${escapeHtml(t("physStatusAssigned"))}${holderLabel}</span>`;
    } else if (pc.status === "revoked") {
      statusBadge = `<span class="badge-revoked">${escapeHtml(t("physStatusRevoked"))}</span>`;
    }

    const actionBtn = pc.status !== "assigned"
      ? `<button type="button" class="danger" onclick="deletePhysicalCardById(${Number(pc.id)})">${escapeHtml(t("deleteBtn"))}</button>`
      : `—`;

    return `
      <tr>
        <td>${escapeHtml(pc.id)}</td>
        <td><b>${escapeHtml(pc.card_code)}</b></td>
        <td>${statusBadge}</td>
        <td>${actionBtn}</td>
      </tr>
    `;
  }).join("");
}

async function deletePhysicalCardById(id) {
  if (!confirm(t("confirmDeletePhysicalCard"))) return;
  const res = await apiRequest(`physical_cards.php?id=${Number(id)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Không thể xóa ID thẻ này.");
    return;
  }
  loadPhysicalCards();
}

async function loadCards() {
  const tbody = document.getElementById("cardsTableBody");
  if (!tbody) return;

  const res = await apiRequest("cards.php");
  cardsCache = Array.isArray(res.data) ? res.data : [];

  tbody.innerHTML = cardsCache.map(c => `
    <tr>
      <td>${escapeHtml(c.id)}</td>
      <td><b>${escapeHtml(c.card_code)}</b></td>
      <td>${escapeHtml(c.holder_code)}</td>
      <td>${escapeHtml(c.full_name)}</td>
      <td>${escapeHtml(c.reader_type)}</td>
      <td>${escapeHtml(c.status)}</td>
      <td>
        <button type="button" onclick="editCardById(${Number(c.id)})">${escapeHtml(t("editBtn"))}</button>
        <button type="button" class="danger" onclick="deleteCardById(${Number(c.id)})">${escapeHtml(t("deleteBtn"))}</button>
      </td>
    </tr>
  `).join("");
}

function editCardById(id) {
  const c = cardsCache.find(item => Number(item.id) === Number(id));
  if (!c) return;
  document.getElementById("card_id").value = c.id;
  document.getElementById("card_code").value = c.card_code || "";
  document.getElementById("holder_code").value = c.holder_code || "";
  document.getElementById("full_name").value = c.full_name || "";
  document.getElementById("reader_type").value = c.reader_type || "student";
  document.getElementById("email").value = c.email || "";
  document.getElementById("phone").value = c.phone || "";
}

function resetCardForm() {
  const form = document.getElementById("cardForm");
  if (form) form.reset();
  const hiddenId = document.getElementById("card_id");
  if (hiddenId) hiddenId.value = "";
}

async function deleteCardById(id) {
  if (!confirm(t("confirmDeleteCard"))) return;
  const res = await apiRequest(`cards.php?id=${Number(id)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Failed to delete card");
    return;
  }
  loadCards();
  loadPhysicalCards();
}

async function revokeCardByCode(cardCode) {
  const cleanCode = String(cardCode || "").trim();
  if (!cleanCode) return;
  if (!confirm(t("confirmRevokeCard", { card: cleanCode }))) return;

  const res = await apiRequest(`cards.php?card_code=${encodeURIComponent(cleanCode)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Failed to delete card");
    return;
  }
  loadCards();
  loadPhysicalCards();
  loadAllLoans();
}

async function loadBooks() {
  const tbody = document.getElementById("booksTableBody");
  if (!tbody) return;

  const res = await apiRequest("books.php");
  booksCache = Array.isArray(res.data) ? res.data : [];

  tbody.innerHTML = booksCache.map(b => `
    <tr>
      <td>${escapeHtml(b.id)}</td>
      <td>${escapeHtml(b.book_code)}</td>
      <td>${escapeHtml(b.title)}</td>
      <td>${escapeHtml(b.author)}</td>
      <td>${escapeHtml(b.category || "")}</td>
      <td>${escapeHtml(b.stock_quantity)}</td>
      <td>
        <button type="button" onclick="editBookById(${Number(b.id)})">${escapeHtml(t("editBtn"))}</button>
        <button type="button" class="danger" onclick="deleteBook(${Number(b.id)})">${escapeHtml(t("deleteBtn"))}</button>
      </td>
    </tr>
  `).join("");
}

function editBookById(id) {
  const b = booksCache.find(item => Number(item.id) === Number(id));
  if (!b) return;
  document.getElementById("book_id").value = b.id;
  document.getElementById("book_code").value = b.book_code || "";
  document.getElementById("title").value = b.title || "";
  document.getElementById("author").value = b.author || "";
  document.getElementById("publisher").value = b.publisher || "";
  document.getElementById("publish_year").value = b.publish_year || "";
  document.getElementById("category").value = b.category || "";
  document.getElementById("isbn").value = b.isbn || "";
  document.getElementById("stock_quantity").value = b.stock_quantity ?? 0;
  document.getElementById("description").value = b.description || "";
}

function resetBookForm() {
  const form = document.getElementById("bookForm");
  if (form) form.reset();
  const hiddenId = document.getElementById("book_id");
  if (hiddenId) hiddenId.value = "";
}

async function deleteBook(id) {
  if (!confirm(t("confirmDeleteBook"))) return;
  const res = await apiRequest(`books.php?id=${Number(id)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Failed to delete book");
    return;
  }
  loadBooks();
}

async function loadAllLoans() {
  const tbody = document.getElementById("loansTableBody");
  if (!tbody) return;

  const res = await apiRequest("loans.php");
  const rows = Array.isArray(res.data) ? res.data : [];

  tbody.innerHTML = rows.map(l => {
    const safeCardCode = escapeHtml(l.card_code);
    const dueDateOnly = String(l.due_date || "").split(" ")[0];
    const status = l.computed_status;

    let actionsHtml = "";
    if (status === "borrowed") {
      actionsHtml = `
        <button type="button" onclick="updateLoanAction(${Number(l.id)}, 'return')">${escapeHtml(t("markReturnedBtn"))}</button>
        <button type="button" onclick="updateLoanAction(${Number(l.id)}, 'mark_overdue')">${escapeHtml(t("markOverdueBtn"))}</button>
      `;
    } else if (status === "overdue") {
      const revokeBtn = l.full_name
        ? `<button type="button" class="danger" onclick="revokeCardByCode('${safeCardCode}')">${escapeHtml(t("deleteOverdueCardBtn"))}</button>`
        : "";
      actionsHtml = `
        <button type="button" onclick="updateLoanAction(${Number(l.id)}, 'return')">${escapeHtml(t("markReturnedBtn"))}</button>
        ${revokeBtn}
        <button type="button" class="danger" onclick="deleteLoanRecord(${Number(l.id)})">${escapeHtml(t("deleteBtn"))}</button>
      `;
    } else {
      // returned hoặc cart: coi như đã xong, hiện nút Xóa để xóa mất luôn
      actionsHtml = `
        <button type="button" class="danger" onclick="deleteLoanRecord(${Number(l.id)})">${escapeHtml(t("deleteBtn"))}</button>
      `;
    }

    return `
      <tr>
        <td>${escapeHtml(l.id)}</td>
        <td><b>${safeCardCode}</b></td>
        <td>${l.full_name ? escapeHtml(l.full_name) : `<i>${escapeHtml(t("cardDeletedText"))}</i>`}</td>
        <td>${escapeHtml(l.title)}</td>
        <td>${escapeHtml(l.quantity)}</td>
        <td>${escapeHtml(dueDateOnly)}</td>
        <td><b>${escapeHtml(status)}</b></td>
        <td>${actionsHtml}</td>
      </tr>
    `;
  }).join("");
}

async function deleteLoanRecord(id) {
  if (!confirm(t("confirmDeleteLoan"))) return;
  const res = await apiRequest(`loans.php?id=${Number(id)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Không thể xóa phiếu mượn.");
    return;
  }
  loadAllLoans();
}


async function updateLoanAction(id, action) {
  const res = await apiRequest("loans.php", "POST", { id: Number(id), action });
  if (!res.success) {
    alert(res.message || "Action failed");
    return;
  }
  loadAllLoans();
  loadBooks();
}

/* ================= READER ================= */
async function initReaderPage() {
  currentRoleView = "reader";
  initDefaultDueDate();
  applyTranslations();
  await verifyReaderCard();
}

async function verifyReaderCard() {
  const inputEl = document.getElementById("reader_card_code");
  const infoBox = document.getElementById("readerInfo");
  const loansBody = document.getElementById("readerLoansBody");
  if (!inputEl || !infoBox) return;

  const code = inputEl.value.trim();
  if (!code) {
    infoBox.style.color = "#dc2626";
    infoBox.textContent = t("cardNotFound");
    readerLoansCache = [];
    if (loansBody) loansBody.innerHTML = "";
    await loadBooksForReader();
    return;
  }

  const res = await apiRequest(`cards.php?card_code=${encodeURIComponent(code)}`);
  if (!res.success || !res.data) {
    infoBox.style.color = "#dc2626";
    infoBox.textContent = res.message || t("cardNotFound");
    readerLoansCache = [];
    if (loansBody) loansBody.innerHTML = "";
    await loadBooksForReader();
    return;
  }

  const c = res.data;
  infoBox.style.color = "#0f766e";
  infoBox.textContent = t("cardMatched", {
    card: c.card_code,
    name: c.full_name,
    type: c.reader_type,
    holder: c.holder_code,
    status: c.status
  });
  await loadReaderLoans(code);
  await loadBooksForReader();
}

async function loadBooksForReader() {
  const tbody = document.getElementById("readerBooksBody");
  if (!tbody) return;

  const res = await apiRequest("books.php");
  const rows = Array.isArray(res.data) ? res.data : [];

  tbody.innerHTML = rows.map(b => {
    const bookId = Number(b.id);
    const activeLoan = readerLoansCache.find(
      l => Number(l.book_id) === bookId && l.status !== "returned"
    );

    let actionHtml = `<button type="button" class="btn" onclick="addToBorrowList(${bookId})">${escapeHtml(t("addBorrowBtn"))}</button>`;
    if (activeLoan) {
      const label = activeLoan.status === "cart" ? t("alreadyInCartBtn") : t("alreadyBorrowedBtn");
      actionHtml = `<button type="button" class="btn" disabled>${escapeHtml(label)}</button>`;
    } else if (Number(b.stock_quantity) < 1) {
      actionHtml = `<button type="button" class="btn" disabled>${escapeHtml(t("outOfStockBtn"))}</button>`;
    }

    return `
      <tr>
        <td>${escapeHtml(b.book_code)}</td>
        <td>${escapeHtml(b.title)}</td>
        <td>${escapeHtml(b.author)}</td>
        <td>${escapeHtml(b.category || "")}</td>
        <td>${escapeHtml(b.stock_quantity)}</td>
        <td>${actionHtml}</td>
      </tr>
    `;
  }).join("");
}

async function addToBorrowList(bookId) {
  const cardCode = (document.getElementById("reader_card_code")?.value || "").trim();
  if (!cardCode) {
    alert(t("cardNotFound"));
    return;
  }

  const dueDateVal = (document.getElementById("due_date")?.value || "").trim();

  const res = await apiRequest("loans.php", "POST", {
    action: "add_to_cart",
    card_code: cardCode,
    book_id: Number(bookId),
    quantity: 1,
    ...(dueDateVal ? { due_date: dueDateVal } : {})
  });

  if (res.message) alert(res.message);
  if (res.success) {
    await loadReaderLoans(cardCode);
    await loadBooksForReader();
  }
}

async function loadReaderLoans(cardCode) {
  const tbody = document.getElementById("readerLoansBody");
  if (!tbody) return;

  const cleanCode = String(cardCode || "").trim();
  if (!cleanCode) {
    readerLoansCache = [];
    tbody.innerHTML = "";
    return;
  }

  const res = await apiRequest(`loans.php?card_code=${encodeURIComponent(cleanCode)}`);
  const rows = Array.isArray(res.data) ? res.data : [];
  readerLoansCache = rows;
  const safeCode = escapeHtml(cleanCode);

  tbody.innerHTML = rows.map(l => {
    const dueDateOnly = String(l.due_date || "").split(" ")[0];
    const actionCell = l.status === "cart"
      ? `<button type="button" class="danger" onclick="removeBorrowItem(${Number(l.id)}, '${safeCode}')">${escapeHtml(t("removeBtn"))}</button>`
      : `—`;

    return `
      <tr>
        <td>${escapeHtml(l.id)}</td>
        <td>${escapeHtml(l.title)}</td>
        <td>1</td>
        <td>${escapeHtml(dueDateOnly)}</td>
        <td><b>${escapeHtml(l.computed_status)}</b></td>
        <td>${actionCell}</td>
      </tr>
    `;
  }).join("");
}

async function removeBorrowItem(id, cardCode) {
  const res = await apiRequest(`loans.php?id=${Number(id)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Failed to remove item");
    return;
  }
  await loadReaderLoans(cardCode);
  await loadBooksForReader();
}

async function checkoutBorrowList() {
  const cardCode = (document.getElementById("reader_card_code")?.value || "").trim();
  if (!cardCode) {
    alert(t("cardNotFound"));
    return;
  }

  const dueDateVal = (document.getElementById("due_date")?.value || "").trim();
  const todayStr = formatLocalYMD(new Date());
  if (!dueDateVal || dueDateVal < todayStr) {
    alert(t("selectReturnDateAlert"));
    return;
  }

  const res = await apiRequest("loans.php", "POST", {
    action: "checkout",
    card_code: cardCode,
    due_date: dueDateVal
  });

  if (res.message) alert(res.message);
  if (res.success) {
    await loadReaderLoans(cardCode);
    await loadBooksForReader();
  }
}
