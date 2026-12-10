<?php
/**
 * Shared Redesigned Modals & Scripts for Shop, Town, and Café Expense Pages
 * - Clean Record & Edit Expense modals (no Subcategory or Payee clutter)
 * - Searchable Category Picker with Instant Quick-Create
 */
$mMeta = match ((int)$divisionId) {
    1 => ['name' => 'Shop', 'slug' => 'shop', 'badge' => 'bg-info-subtle text-info border-info-subtle'],
    2 => ['name' => 'Town', 'slug' => 'town', 'badge' => 'bg-primary-subtle text-primary border-primary-subtle'],
    3 => ['name' => 'Café', 'slug' => 'cafe', 'badge' => 'bg-danger-subtle text-danger border-danger-subtle'],
    default => ['name' => 'Division', 'slug' => 'shop', 'badge' => 'bg-light text-dark'],
};
$mCategories = $shopCategories ?? $townCategories ?? $cafeCategories ?? [];
$mEndpoint = e(BASE_URL) . '/expenses/' . $mMeta['slug'] . '.php';
$mCsrfToken = csrf_token();
?>

<!-- ======================================================================= -->
<!-- MODAL: ADD EXPENSE (REDESIGNED CLEAN FORM)                              -->
<!-- ======================================================================= -->
<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-labelledby="addExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="addExpenseModalLabel" style="font-size: 1.05rem;">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 30px; height: 30px; font-size: 0.95rem;">
                        <i class="bi bi-plus-lg"></i>
                    </span>
                    <span>Record <?= e($mMeta['name']) ?> Expense</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= $mEndpoint ?>" id="addExpenseForm" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="modal-body p-4 p-md-4">
                    <div class="row g-3 g-md-4">
                        <!-- Expense Date -->
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_expense_date">Expense Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="add_expense_date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <!-- Searchable Quick-Create Category -->
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_category_search">Category <span class="text-danger">*</span></label>
                            <div class="tte-cat-picker" id="add_cat_picker">
                                <input type="hidden" name="category_id" id="add_category_id" required>
                                <input type="text" class="form-control tte-cat-picker-input" id="add_category_search" placeholder="Search or create category..." autocomplete="off">
                                <i class="bi bi-chevron-down tte-cat-picker-caret"></i>
                                <div class="tte-cat-dropdown" id="add_category_dropdown"></div>
                            </div>
                        </div>

                        <!-- Amount -->
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_amount">Amount (Rs.) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" min="0.01" class="form-control tabular-nums" id="add_amount" name="amount" placeholder="0.00" required>
                            </div>
                        </div>

                        <!-- Payment Method -->
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_payment_method">Payment Method <span class="text-danger">*</span></label>
                            <select class="form-select" id="add_payment_method" name="payment_method" required onchange="toggleChequeFields(this.value, 'add')">
                                <option value="Cash" selected>Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Petty Cash">Petty Cash</option>
                            </select>

                            <div id="add_petty_cash_hint" class="small mt-1 text-muted" style="display: none;">
                                <i class="bi bi-info-circle me-1"></i>Available:
                                <strong class="<?= $pettyCashStatus['balance'] > 0 ? 'text-success' : 'text-danger' ?>">
                                    Rs. <?= format_currency($pettyCashStatus['balance']) ?>
                                </strong>
                            </div>
                        </div>

                        <!-- Description -->
                        <div class="col-12">
                            <label class="form-label" for="add_description">Description <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="add_description" name="description" rows="2" placeholder="What was this expense for?" required></textarea>
                        </div>

                        <!-- Cheque Details Container -->
                        <div class="col-12" id="add_cheque_container" style="display: none;">
                            <div class="p-3 bg-light rounded-3 border">
                                <h6 class="fw-bold text-dark mb-2 small"><i class="bi bi-credit-card-2-front me-1 text-primary"></i>Cheque Details</h6>
                                <div class="row g-2">
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small" for="add_cheque_number">Cheque No. <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="add_cheque_number" name="cheque_number" placeholder="CHQ-981240">
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small" for="add_cheque_bank_name">Bank <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="add_cheque_bank_name" name="cheque_bank_name" placeholder="Commercial Bank">
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small" for="add_cheque_date">Cheque Date <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control form-control-sm" id="add_cheque_date" name="cheque_date">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-3">
                    <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Save Expense
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: EDIT EXPENSE (CLEAN FORM)                                        -->
<!-- ======================================================================= -->
<div class="modal fade" id="editExpenseModal" tabindex="-1" aria-labelledby="editExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="editExpenseModalLabel" style="font-size: 1.05rem;">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 30px; height: 30px; font-size: 0.95rem;">
                        <i class="bi bi-pencil-square"></i>
                    </span>
                    <span>Edit <?= e($mMeta['name']) ?> Expense</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= $mEndpoint ?>" id="editExpenseForm" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="expense_id" id="edit_expense_id">

                <div class="modal-body p-4 p-md-4">
                    <div class="row g-3 g-md-4">
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="edit_expense_date">Expense Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="edit_expense_date" name="expense_date" required>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="edit_category_search">Category <span class="text-danger">*</span></label>
                            <div class="tte-cat-picker" id="edit_cat_picker">
                                <input type="hidden" name="category_id" id="edit_category_id" required>
                                <input type="text" class="form-control tte-cat-picker-input" id="edit_category_search" placeholder="Search or create category..." autocomplete="off">
                                <i class="bi bi-chevron-down tte-cat-picker-caret"></i>
                                <div class="tte-cat-dropdown" id="edit_category_dropdown"></div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="edit_amount">Amount (Rs.) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" min="0.01" class="form-control tabular-nums" id="edit_amount" name="amount" required>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="edit_payment_method">Payment Method <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_payment_method" name="payment_method" required onchange="toggleChequeFields(this.value, 'edit')">
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Petty Cash">Petty Cash</option>
                            </select>

                            <div id="edit_petty_cash_hint" class="small mt-1 text-muted" style="display: none;">
                                <i class="bi bi-info-circle me-1"></i>Available:
                                <strong class="text-success">Rs. <?= format_currency($pettyCashStatus['balance']) ?></strong>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="edit_description">Description <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="edit_description" name="description" rows="2" required></textarea>
                        </div>

                        <div class="col-12" id="edit_cheque_container" style="display: none;">
                            <div class="p-3 bg-light rounded-3 border">
                                <h6 class="fw-bold text-dark mb-2 small"><i class="bi bi-credit-card-2-front me-1 text-primary"></i>Cheque Details</h6>
                                <div class="row g-2">
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small" for="edit_cheque_number">Cheque No. <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="edit_cheque_number" name="cheque_number">
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small" for="edit_cheque_bank_name">Bank <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="edit_cheque_bank_name" name="cheque_bank_name">
                                    </div>
                                    <div class="col-12 col-sm-4">
                                        <label class="form-label small" for="edit_cheque_date">Cheque Date <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control form-control-sm" id="edit_cheque_date" name="cheque_date">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-3">
                    <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Update Expense
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: VIEW EXPENSE DETAILS                                             -->
<!-- ======================================================================= -->
<div class="modal fade" id="viewExpenseModal" tabindex="-1" aria-labelledby="viewExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold mb-0" id="viewExpenseModalLabel" style="font-size: 1.05rem;">
                    <i class="bi bi-info-circle text-primary me-2"></i>Expense Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="viewExpenseBody">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
            </div>
            <div class="modal-footer border-top bg-light-subtle px-4 py-2">
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: CONFIRM SOFT DELETE                                              -->
<!-- ======================================================================= -->
<div class="modal fade" id="deleteExpenseModal" tabindex="-1" aria-labelledby="deleteExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold text-danger mb-0" id="deleteExpenseModalLabel" style="font-size: 1.05rem;">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Remove Expense
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= $mEndpoint ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="expense_id" id="delete_expense_id">

                <div class="modal-body p-4">
                    <p class="mb-2">Are you sure you want to remove this expense record?</p>
                    <div class="p-3 bg-light rounded-3 border mb-3 small">
                        <div><strong>Description:</strong> <span id="delete_desc"></span></div>
                        <div><strong>Amount:</strong> Rs. <span id="delete_amount"></span></div>
                    </div>
                    <div class="alert alert-info py-2 small mb-0">
                        <i class="bi bi-shield-check me-1"></i>This action is an audit-friendly soft delete. If paid by Petty Cash, the fund deduction will be automatically restored.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-2">
                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm px-3">
                        <i class="bi bi-trash me-1"></i> Yes, Remove Record
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const divisionEndpoint = <?= json_encode($mEndpoint) ?>;
const divisionCsrfToken = <?= json_encode($mCsrfToken) ?>;
const divisionCategories = <?= json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'category_name' => $c['category_name']], $mCategories)) ?>;

/**
 * Searchable Category Picker with Instant Quick-Create
 */
function initCategoryPicker(prefix) {
    const picker = document.getElementById(prefix + '_cat_picker');
    const hiddenInput = document.getElementById(prefix + '_category_id');
    const searchInput = document.getElementById(prefix + '_category_search');
    const dropdown = document.getElementById(prefix + '_category_dropdown');
    if (!picker || !hiddenInput || !searchInput || !dropdown) return;

    let activeIdx = -1;

    const selectCategory = (cat) => {
        hiddenInput.value = cat.id;
        searchInput.value = cat.category_name;
        searchInput.classList.remove('is-invalid');
        dropdown.classList.remove('show');
        const nextField = document.getElementById(prefix + '_amount');
        if (nextField) nextField.focus();
    };

    const updateActiveHighlight = () => {
        const opts = dropdown.querySelectorAll('.tte-cat-option');
        opts.forEach((el, i) => {
            el.classList.toggle('kb-active', i === activeIdx);
            if (i === activeIdx) el.scrollIntoView({ block: 'nearest' });
        });
    };

    const renderOptions = (query) => {
        const q = (query || '').trim().toLowerCase();
        dropdown.innerHTML = '';
        activeIdx = -1;

        const filtered = divisionCategories.filter(c =>
            c.category_name.toLowerCase().includes(q)
        );

        filtered.forEach(cat => {
            const item = document.createElement('div');
            item.className = 'tte-cat-option' + (String(hiddenInput.value) === String(cat.id) ? ' selected' : '');
            item.innerHTML = `<span>${escapeHtml(cat.category_name)}</span>` +
                (String(hiddenInput.value) === String(cat.id) ? '<i class="bi bi-check2 text-primary"></i>' : '');
            item.addEventListener('mousedown', (e) => {
                e.preventDefault();
                selectCategory(cat);
            });
            item._catData = cat;
            dropdown.appendChild(item);
        });

        const exactExists = divisionCategories.some(c => c.category_name.toLowerCase() === q);
        if (q.length >= 2 && !exactExists) {
            const rawName = query.trim();
            const createBtn = document.createElement('div');
            createBtn.className = 'tte-cat-option create-new';
            createBtn.innerHTML = `<span><i class="bi bi-plus-circle me-1"></i> Create "${escapeHtml(rawName)}"</span><span class="small opacity-75">Enter</span>`;
            const triggerCreate = async () => {
                createBtn.innerHTML = '<span><span class="spinner-border spinner-border-sm me-1"></span> Creating...</span>';
                try {
                    const body = new URLSearchParams({
                        action: 'quick_create_category',
                        csrf_token: divisionCsrfToken,
                        category_name: rawName
                    });
                    const resp = await fetch(divisionEndpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: body.toString()
                    });
                    const res = await resp.json();
                    if (res.success && res.category) {
                        const exists = divisionCategories.some(c => String(c.id) === String(res.category.id));
                        if (!exists) {
                            divisionCategories.push(res.category);
                            divisionCategories.sort((a, b) => a.category_name.localeCompare(b.category_name));
                        }
                        selectCategory(res.category);
                    } else {
                        alert(res.message || 'Could not create category.');
                        renderOptions(rawName);
                    }
                } catch (err) {
                    alert('Failed to create category.');
                    renderOptions(rawName);
                }
            };
            createBtn._triggerCreate = triggerCreate;
            createBtn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                triggerCreate();
            });
            dropdown.appendChild(createBtn);
        } else if (filtered.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-muted small text-center py-2';
            empty.textContent = q.length < 2 ? 'Type at least 2 characters to create...' : 'No matching categories';
            dropdown.appendChild(empty);
        }
    };

    searchInput.addEventListener('keydown', (e) => {
        const opts = dropdown.querySelectorAll('.tte-cat-option');
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!dropdown.classList.contains('show')) {
                renderOptions(searchInput.value);
                dropdown.classList.add('show');
            }
            if (opts.length > 0) {
                activeIdx = (activeIdx + 1) % opts.length;
                updateActiveHighlight();
            }
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (opts.length > 0) {
                activeIdx = (activeIdx <= 0) ? opts.length - 1 : activeIdx - 1;
                updateActiveHighlight();
            }
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            e.stopPropagation();

            if (activeIdx >= 0 && opts[activeIdx]) {
                const chosen = opts[activeIdx];
                if (typeof chosen._triggerCreate === 'function') {
                    chosen._triggerCreate();
                } else if (chosen._catData) {
                    selectCategory(chosen._catData);
                }
                return;
            }

            const createBtn = dropdown.querySelector('.tte-cat-option.create-new');
            if (createBtn && typeof createBtn._triggerCreate === 'function') {
                createBtn._triggerCreate();
                return;
            }

            const q = searchInput.value.trim().toLowerCase();
            const match = divisionCategories.find(c => c.category_name.toLowerCase() === q)
                || divisionCategories.find(c => c.category_name.toLowerCase().includes(q));
            if (match) {
                selectCategory(match);
            }
        } else if (e.key === 'Escape') {
            dropdown.classList.remove('show');
        }
    });

    searchInput.addEventListener('focus', () => {
        renderOptions('');
        dropdown.classList.add('show');
    });

    searchInput.addEventListener('input', () => {
        hiddenInput.value = '';
        renderOptions(searchInput.value);
        dropdown.classList.add('show');
    });

    searchInput.addEventListener('blur', () => {
        setTimeout(() => {
            dropdown.classList.remove('show');
            if (hiddenInput.value) {
                const sel = divisionCategories.find(c => String(c.id) === String(hiddenInput.value));
                if (sel) searchInput.value = sel.category_name;
            }
        }, 160);
    });
}

function initExpenseFormKeyboardNav(prefix) {
    const form = document.getElementById(prefix + 'ExpenseForm');
    if (!form) return;

    const focusEl = (id) => {
        const el = document.getElementById(id);
        if (el) {
            el.focus();
            if (el.select && el.type !== 'date') el.select();
        }
    };

    const bindEnterNext = (id, getNextId) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const nextId = typeof getNextId === 'function' ? getNextId() : getNextId;
                if (nextId) focusEl(nextId);
            }
        });
    };

    bindEnterNext(prefix + '_expense_date', prefix + '_category_search');
    bindEnterNext(prefix + '_amount', prefix + '_payment_method');
    bindEnterNext(prefix + '_payment_method', () => {
        const method = document.getElementById(prefix + '_payment_method').value;
        return (method === 'Cheque') ? (prefix + '_cheque_number') : (prefix + '_description');
    });
    bindEnterNext(prefix + '_cheque_number', prefix + '_cheque_bank_name');
    bindEnterNext(prefix + '_cheque_bank_name', prefix + '_cheque_date');
    bindEnterNext(prefix + '_cheque_date', prefix + '_description');

    const descEl = document.getElementById(prefix + '_description');
    if (descEl) {
        descEl.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });
    }
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

document.addEventListener('DOMContentLoaded', () => {
    initCategoryPicker('add');
    initCategoryPicker('edit');
    initExpenseFormKeyboardNav('add');
    initExpenseFormKeyboardNav('edit');

    const addModal = document.getElementById('addExpenseModal');
    if (addModal) {
        addModal.addEventListener('shown.bs.modal', () => {
            const dateEl = document.getElementById('add_expense_date');
            if (dateEl) dateEl.focus();
        });
    }

    ['addExpenseForm', 'editExpenseForm'].forEach(formId => {
        const form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', (e) => {
            const prefix = formId.startsWith('add') ? 'add' : 'edit';
            const hidden = document.getElementById(prefix + '_category_id');
            const search = document.getElementById(prefix + '_category_search');
            if (!hidden.value) {
                e.preventDefault();
                search.classList.add('is-invalid');
                search.focus();
            }
        });
    });
});

function toggleChequeFields(method, prefix) {
    const container = document.getElementById(prefix + '_cheque_container');
    const chqNo = document.getElementById(prefix + '_cheque_number');
    const chqBank = document.getElementById(prefix + '_cheque_bank_name');
    const chqDate = document.getElementById(prefix + '_cheque_date');
    const pcHint = document.getElementById(prefix + '_petty_cash_hint');

    if (method === 'Cheque') {
        container.style.display = 'block';
        chqNo.required = true;
        chqBank.required = true;
        chqDate.required = true;
    } else {
        container.style.display = 'none';
        chqNo.required = false;
        chqBank.required = false;
        chqDate.required = false;
    }

    if (pcHint) {
        pcHint.style.display = (method === 'Petty Cash') ? 'block' : 'none';
    }
}

function viewExpense(id) {
    const modal = new bootstrap.Modal(document.getElementById('viewExpenseModal'));
    const body = document.getElementById('viewExpenseBody');
    body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>';
    modal.show();

    fetch(divisionEndpoint + '?action=get_expense&id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success && data.expense) {
                const e = data.expense;
                let chequeHtml = '';
                if (e.payment_method === 'Cheque') {
                    chequeHtml = `
                        <div class="mt-3 p-3 bg-light rounded-3 border">
                            <h6 class="fw-bold small text-muted mb-2">Cheque Information</h6>
                            <div class="row g-2 small">
                                <div class="col-6"><strong>Number:</strong> ${escapeHtml(e.cheque_number || '-')}</div>
                                <div class="col-6"><strong>Bank:</strong> ${escapeHtml(e.cheque_bank_name || '-')}</div>
                                <div class="col-12"><strong>Cheque Date:</strong> ${escapeHtml(e.cheque_date || '-')}</div>
                            </div>
                        </div>
                    `;
                }

                let historyHtml = '';
                if (data.history && data.history.length > 0) {
                    historyHtml = `
                        <div class="mt-3 pt-3 border-top">
                            <h6 class="fw-bold small text-dark mb-2">
                                <i class="bi bi-clock-history text-primary me-1"></i> Audit & Edit History (${data.history.length})
                            </h6>
                            <div class="timeline small" style="max-height: 180px; overflow-y: auto;">
                    `;
                    data.history.forEach(h => {
                        let badgeClass = h.action === 'CREATE' ? 'bg-success' : (h.action === 'UPDATE' ? 'bg-primary' : 'bg-danger');
                        historyHtml += `
                            <div class="p-2 mb-2 bg-light rounded border">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="badge ${badgeClass}" style="font-size: 0.7rem;">${escapeHtml(h.action)}</span>
                                    <span class="text-muted" style="font-size: 0.72rem;">${escapeHtml(h.created_at)}</span>
                                </div>
                                <div class="fw-medium text-dark small">${escapeHtml(h.summary || 'Record modified')}</div>
                                <div class="text-muted" style="font-size: 0.7rem;">By: ${escapeHtml(h.admin_name)}</div>
                            </div>
                        `;
                    });
                    historyHtml += '</div></div>';
                }

                body.innerHTML = `
                    <div class="d-flex justify-content-between align-items-start mb-3 pb-2 border-bottom">
                        <div>
                            <span class="badge <?= e($mMeta['badge']) ?> border mb-1"><?= e($mMeta['name']) ?></span>
                            <h5 class="fw-bold mb-0 text-dark">${escapeHtml(e.category_name)}</h5>
                        </div>
                        <div class="text-end">
                            <span class="fs-5 fw-bold text-dark tabular-nums">Rs. ${Number(e.amount).toLocaleString(undefined, {minimumFractionDigits: 2})}</span>
                            <span class="badge bg-light text-dark border d-block mt-1">${escapeHtml(e.payment_method)}</span>
                        </div>
                    </div>
                    <div class="small">
                        <div class="mb-2"><strong>Expense Date:</strong> ${escapeHtml(e.expense_date)}</div>
                        <div class="mb-2"><strong>Description:</strong> <span class="text-secondary">${escapeHtml(e.description)}</span></div>
                        <div class="mb-1 text-muted" style="font-size: 0.75rem;">Created: ${escapeHtml(e.created_at)}</div>
                        ${e.updated_at ? `<div class="text-muted" style="font-size: 0.75rem;">Last Modified: ${escapeHtml(e.updated_at)}</div>` : ''}
                    </div>
                    ${chequeHtml}
                    ${historyHtml}
                `;
            } else {
                body.innerHTML = '<div class="alert alert-danger py-2 small">' + escapeHtml(data.message || 'Error loading expense details') + '</div>';
            }
        })
        .catch(() => {
            body.innerHTML = '<div class="alert alert-danger py-2 small">Failed to retrieve record.</div>';
        });
}

function editExpense(id) {
    fetch(divisionEndpoint + '?action=get_expense&id=' + id)
        .then(r => r.json())
        .then(data => {
            if (data.success && data.expense) {
                const exp = data.expense;
                document.getElementById('edit_expense_id').value = exp.id;
                document.getElementById('edit_expense_date').value = exp.expense_date;
                document.getElementById('edit_category_id').value = exp.category_id;
                document.getElementById('edit_category_search').value = exp.category_name || '';
                document.getElementById('edit_description').value = exp.description;
                document.getElementById('edit_amount').value = exp.amount;
                document.getElementById('edit_payment_method').value = exp.payment_method;

                if (exp.payment_method === 'Cheque') {
                    document.getElementById('edit_cheque_number').value = exp.cheque_number || '';
                    document.getElementById('edit_cheque_bank_name').value = exp.cheque_bank_name || '';
                    document.getElementById('edit_cheque_date').value = exp.cheque_date || '';
                } else {
                    document.getElementById('edit_cheque_number').value = '';
                    document.getElementById('edit_cheque_bank_name').value = '';
                    document.getElementById('edit_cheque_date').value = '';
                }

                toggleChequeFields(exp.payment_method, 'edit');
                const modal = new bootstrap.Modal(document.getElementById('editExpenseModal'));
                modal.show();
            } else {
                alert(data.message || 'Error loading record for edit.');
            }
        })
        .catch(() => alert('Failed to connect to server.'));
}

function confirmDeleteExpense(id, description, amount) {
    document.getElementById('delete_expense_id').value = id;
    document.getElementById('delete_desc').textContent = description;
    document.getElementById('delete_amount').textContent = amount;
    const modal = new bootstrap.Modal(document.getElementById('deleteExpenseModal'));
    modal.show();
}
</script>
