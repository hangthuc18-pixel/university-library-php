const API_BASE = "/university_library/api";
let currentRoleView = null;
let cardsCache = [];
let booksCache = [];

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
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
    loadCards();
    loadBooks();
    loadAllLoans();
  } else if (currentRoleView === "reader") {
    loadBooksForReader();
    verifyReaderCard();
  }
}

/* ================= LIBRARIAN ================= */
function initLibrarianPage() {
  currentRoleView = "librarian";
  applyTranslations();
  loadCards();
  loadBooks();
  loadAllLoans();

  const cardForm = document.getElementById("cardForm");
  if (cardForm) {
    cardForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const id = document.getElementById("card_id").value.trim();
      const payload = {
        ...(id ? { id: Number(id) } : {}),
        card_code: document.getElementById("card_code").value.trim(),
        holder_code: document.getElementById("holder_code").value.trim(),
        full_name: document.getElementById("full_name").value.trim(),
        reader_type: document.getElementById("reader_type").value,
        email: document.getElementById("email").value.trim(),
        phone: document.getElementById("phone").value.trim(),
        status: "active"
      };

      const res = await apiRequest("cards.php", id ? "PUT" : "POST", payload);
      if (!res.success) {
        alert(res.message || "Failed to save card");
        return;
      }
      resetCardForm();
      loadCards();
    });
  }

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
    return `
      <tr>
        <td>${escapeHtml(l.id)}</td>
        <td><b>${safeCardCode}</b></td>
        <td>${l.full_name ? escapeHtml(l.full_name) : `<i>${escapeHtml(t("cardDeletedText"))}</i>`}</td>
        <td>${escapeHtml(l.title)}</td>
        <td>${escapeHtml(l.quantity)}</td>
        <td>${escapeHtml(l.due_date)}</td>
        <td><b>${escapeHtml(l.computed_status)}</b></td>
        <td>
          <button type="button" onclick="updateLoanAction(${Number(l.id)}, 'return')">${escapeHtml(t("markReturnedBtn"))}</button>
          <button type="button" onclick="updateLoanAction(${Number(l.id)}, 'mark_overdue')">${escapeHtml(t("markOverdueBtn"))}</button>
          <button type="button" class="danger" onclick="revokeCardByCode('${safeCardCode}')">${escapeHtml(t("deleteOverdueCardBtn"))}</button>
        </td>
      </tr>
    `;
  }).join("");
}

async function updateLoanAction(id, action) {
  const res = await apiRequest("loans.php", "POST", { id: Number(id), action });
  if (!res.success) {
    alert(res.message || "Action failed");
    return;
  }
  loadAllLoans();
}

/* ================= READER ================= */
function initReaderPage() {
  currentRoleView = "reader";
  applyTranslations();
  loadBooksForReader();
  verifyReaderCard();
}

async function verifyReaderCard() {
  const inputEl = document.getElementById("reader_card_code");
  const infoBox = document.getElementById("readerInfo");
  const loansBody = document.getElementById("readerLoansBody");
  if (!inputEl || !infoBox) return;

  const code = inputEl.value.trim();
  if (!code) {
    infoBox.textContent = "";
    if (loansBody) loansBody.innerHTML = "";
    return;
  }

  const res = await apiRequest(`cards.php?card_code=${encodeURIComponent(code)}`);
  if (!res.success || !res.data) {
    infoBox.style.color = "#dc2626";
    infoBox.textContent = t("cardNotFound");
    if (loansBody) loansBody.innerHTML = "";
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
  loadReaderLoans(code);
}

async function loadBooksForReader() {
  const tbody = document.getElementById("readerBooksBody");
  if (!tbody) return;

  const res = await apiRequest("books.php");
  const rows = Array.isArray(res.data) ? res.data : [];

  tbody.innerHTML = rows.map(b => `
    <tr>
      <td>${escapeHtml(b.book_code)}</td>
      <td>${escapeHtml(b.title)}</td>
      <td>${escapeHtml(b.author)}</td>
      <td>${escapeHtml(b.category || "")}</td>
      <td>${escapeHtml(b.stock_quantity)}</td>
      <td><input type="number" id="qty_${Number(b.id)}" value="1" min="1" style="width:65px" /></td>
      <td><button type="button" class="btn" onclick="addToBorrowList(${Number(b.id)})">${escapeHtml(t("addBorrowBtn"))}</button></td>
    </tr>
  `).join("");
}

async function addToBorrowList(bookId) {
  const cardCode = (document.getElementById("reader_card_code")?.value || "").trim();
  if (!cardCode) {
    alert(t("cardNotFound"));
    return;
  }

  const qtyInput = document.getElementById(`qty_${Number(bookId)}`);
  const quantity = Math.max(1, parseInt(qtyInput ? qtyInput.value : "1", 10) || 1);

  const res = await apiRequest("loans.php", "POST", {
    action: "add_to_cart",
    card_code: cardCode,
    book_id: Number(bookId),
    quantity
  });

  if (res.message) alert(res.message);
  if (res.success) {
    loadReaderLoans(cardCode);
  }
}

async function loadReaderLoans(cardCode) {
  const tbody = document.getElementById("readerLoansBody");
  if (!tbody) return;

  const cleanCode = String(cardCode || "").trim();
  if (!cleanCode) {
    tbody.innerHTML = "";
    return;
  }

  const res = await apiRequest(`loans.php?card_code=${encodeURIComponent(cleanCode)}`);
  const rows = Array.isArray(res.data) ? res.data : [];
  const safeCode = escapeHtml(cleanCode);

  tbody.innerHTML = rows.map(l => `
    <tr>
      <td>${escapeHtml(l.id)}</td>
      <td>${escapeHtml(l.title)}</td>
      <td><input type="number" id="edit_qty_${Number(l.id)}" value="${Number(l.quantity)}" min="1" style="width:65px" /></td>
      <td>${escapeHtml(l.due_date)}</td>
      <td><b>${escapeHtml(l.computed_status)}</b></td>
      <td>
        <button type="button" onclick="updateBorrowQty(${Number(l.id)}, '${safeCode}')">${escapeHtml(t("updateQtyBtn"))}</button>
        <button type="button" class="danger" onclick="removeBorrowItem(${Number(l.id)}, '${safeCode}')">${escapeHtml(t("removeBtn"))}</button>
      </td>
    </tr>
  `).join("");
}

async function updateBorrowQty(id, cardCode) {
  const qtyInput = document.getElementById(`edit_qty_${Number(id)}`);
  const quantity = Math.max(1, parseInt(qtyInput ? qtyInput.value : "1", 10) || 1);

  const res = await apiRequest("loans.php", "PUT", { id: Number(id), quantity });
  if (!res.success) {
    alert(res.message || "Failed to update quantity");
    return;
  }
  loadReaderLoans(cardCode);
}

async function removeBorrowItem(id, cardCode) {
  const res = await apiRequest(`loans.php?id=${Number(id)}`, "DELETE");
  if (!res.success) {
    alert(res.message || "Failed to remove item");
    return;
  }
  loadReaderLoans(cardCode);
}

async function checkoutBorrowList() {
  const cardCode = (document.getElementById("reader_card_code")?.value || "").trim();
  if (!cardCode) {
    alert(t("cardNotFound"));
    return;
  }

  const res = await apiRequest("loans.php", "POST", {
    action: "checkout",
    card_code: cardCode
  });

  if (res.message) alert(res.message);
  if (res.success) {
    loadReaderLoans(cardCode);
  }
}