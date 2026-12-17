(() => {
  'use strict';

  const layout = document.querySelector('.pos-layout');
  if (!layout) return;

  const csrfToken = layout.dataset.csrf || '';
  const searchInput = document.getElementById('productSearch');
  const categoryFilter = document.getElementById('categoryFilter');
  const tiles = Array.from(document.querySelectorAll('.product-tile'));
  const cartItemsEl = document.getElementById('cartItems');
  const cartTotalEl = document.getElementById('cartTotal');
  const paymentMethodEl = document.getElementById('paymentMethod');
  const paidAmountEl = document.getElementById('paidAmount');
  const changeAmountEl = document.getElementById('changeAmount');
  const txNoteEl = document.getElementById('txNote');
  const checkoutBtn = document.getElementById('checkoutBtn');
  const clearCartBtn = document.getElementById('clearCartBtn');
  const feedbackEl = document.getElementById('posFeedback');
  const receiptModal = document.getElementById('receiptModal');
  const receiptContent = document.getElementById('receiptContent');
  const printReceiptBtn = document.getElementById('printReceiptBtn');
  const closeReceiptBtn = document.getElementById('closeReceiptBtn');

  /** @type {Map<number, {id:number, sku:string, name:string, unit:string, price:number, stock:number, qty:number}>} */
  const cart = new Map();

  const fmtRp = (num) => 'Rp ' + Math.round(Number(num) || 0).toLocaleString('id-ID');

  const escapeHtml = (str) =>
    String(str).replace(/[&<>"']/g, (ch) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;',
    }[ch]));

  const showError = (msg) => {
    feedbackEl.textContent = msg;
    feedbackEl.classList.remove('hidden');
  };

  const clearError = () => {
    feedbackEl.textContent = '';
    feedbackEl.classList.add('hidden');
  };

  const getTotal = () => {
    let total = 0;
    cart.forEach((item) => { total += item.price * item.qty; });
    return total;
  };

  const updateChangeAndButton = () => {
    const total = getTotal();
    let paid = Number(paidAmountEl.value) || 0;
    if (paymentMethodEl.value !== 'CASH' && paid === 0 && total > 0) {
      paid = total;
      paidAmountEl.value = String(total);
    }
    const change = Math.max(0, paid - total);
    changeAmountEl.textContent = fmtRp(change);
    checkoutBtn.disabled = cart.size === 0 || (paymentMethodEl.value === 'CASH' && paid < total);
  };

  const renderCart = () => {
    if (cart.size === 0) {
      cartItemsEl.innerHTML = '<div class="empty-cell">Belum ada item dipilih.</div>';
      cartTotalEl.textContent = fmtRp(0);
      updateChangeAndButton();
      return;
    }

    let html = '';
    cart.forEach((item) => {
      html += `
        <div class="cart-row" data-id="${item.id}">
          <div class="cart-row-info">
            <div class="cart-row-name">${escapeHtml(item.name)}</div>
            <div class="cart-row-price">${fmtRp(item.price)} x ${item.qty} = <strong>${fmtRp(item.price * item.qty)}</strong></div>
          </div>
          <div class="qty-ctrl">
            <button type="button" class="qty-btn" data-act="dec" data-id="${item.id}">-</button>
            <span class="qty-num">${item.qty}</span>
            <button type="button" class="qty-btn" data-act="inc" data-id="${item.id}">+</button>
            <button type="button" class="qty-btn" data-act="rm" data-id="${item.id}" title="Hapus">&times;</button>
          </div>
        </div>
      `;
    });

    cartItemsEl.innerHTML = html;
    cartTotalEl.textContent = fmtRp(getTotal());
    updateChangeAndButton();
  };

  const addToCart = (tile) => {
    clearError();
    const id = Number(tile.dataset.id);
    const stock = Number(tile.dataset.stock);
    if (stock <= 0) return;

    const existing = cart.get(id);
    if (existing) {
      if (existing.qty >= stock) {
        showError(`Stok "${existing.name}" tersisa ${stock} ${existing.unit}.`);
        return;
      }
      existing.qty += 1;
    } else {
      cart.set(id, {
        id,
        sku: tile.dataset.sku || '',
        name: tile.dataset.name || '',
        unit: tile.dataset.unit || 'pcs',
        price: Number(tile.dataset.price) || 0,
        stock,
        qty: 1,
      });
    }
    renderCart();
  };

  tiles.forEach((tile) => tile.addEventListener('click', () => addToCart(tile)));

  cartItemsEl.addEventListener('click', (ev) => {
    const btn = ev.target.closest('button[data-act]');
    if (!btn) return;
    const id = Number(btn.dataset.id);
    const act = btn.dataset.act;
    const item = cart.get(id);
    if (!item) return;

    clearError();
    if (act === 'inc') {
      if (item.qty >= item.stock) {
        showError(`Stok "${item.name}" tersisa ${item.stock} ${item.unit}.`);
        return;
      }
      item.qty += 1;
    } else if (act === 'dec') {
      item.qty -= 1;
      if (item.qty <= 0) cart.delete(id);
    } else if (act === 'rm') {
      cart.delete(id);
    }
    renderCart();
  });

  clearCartBtn.addEventListener('click', () => {
    cart.clear();
    paidAmountEl.value = '0';
    txNoteEl.value = '';
    clearError();
    renderCart();
  });

  const filterProducts = () => {
    const q = searchInput.value.trim().toLowerCase();
    const cat = categoryFilter.value;
    tiles.forEach((tile) => {
      const matchText =
        (tile.dataset.name || '').toLowerCase().includes(q) ||
        (tile.dataset.sku || '').toLowerCase().includes(q);
      const matchCat = cat === '' || tile.dataset.category === cat;
      tile.style.display = matchText && matchCat ? '' : 'none';
    });
  };

  searchInput.addEventListener('input', filterProducts);
  categoryFilter.addEventListener('change', filterProducts);

  // Dukungan scan barcode / Enter langsung tambah ke keranjang jika SKU cocok persis
  searchInput.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter') {
      ev.preventDefault();
      const q = searchInput.value.trim().toLowerCase();
      const exact = tiles.find((t) => (t.dataset.sku || '').toLowerCase() === q && !t.disabled);
      if (exact) {
        addToCart(exact);
        searchInput.value = '';
        filterProducts();
      }
    }
  });

  // Pintasan keyboard F2 fokus ke pencarian
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'F2') {
      ev.preventDefault();
      searchInput.focus();
      searchInput.select();
    }
  });

  paidAmountEl.addEventListener('input', updateChangeAndButton);
  paymentMethodEl.addEventListener('change', () => {
    if (paymentMethodEl.value !== 'CASH') {
      paidAmountEl.value = String(getTotal());
    }
    updateChangeAndButton();
  });

  document.querySelectorAll('.quick-cash button').forEach((btn) => {
    btn.addEventListener('click', () => {
      const val = btn.dataset.cash;
      paidAmountEl.value = val === 'exact' ? String(getTotal()) : val;
      updateChangeAndButton();
    });
  });

  const renderReceipt = (receipt) => {
    const itemsHtml = receipt.items.map((it) => `
      <div>
        <div>${escapeHtml(it.name)}</div>
        <div class="receipt-line">
          <span>${it.qty} ${escapeHtml(it.unit)} x ${fmtRp(it.unit_price_snapshot)}</span>
          <span>${fmtRp(it.subtotal)}</span>
        </div>
      </div>
    `).join('');

    receiptContent.innerHTML = `
      <h3>POS UMKM</h3>
      <div class="receipt-center">
        <div>${escapeHtml(receipt.invoice_no)}</div>
        <div>${escapeHtml(receipt.created_at)}</div>
        <div>Kasir: ${escapeHtml(receipt.cashier_name)}</div>
      </div>
      <div class="receipt-divider"></div>
      ${itemsHtml}
      <div class="receipt-divider"></div>
      <div class="receipt-line receipt-total"><span>TOTAL</span><span>${fmtRp(receipt.total_amount)}</span></div>
      <div class="receipt-line"><span>BAYAR (${escapeHtml(receipt.payment_method)})</span><span>${fmtRp(receipt.paid_amount)}</span></div>
      <div class="receipt-line"><span>KEMBALI</span><span>${fmtRp(receipt.change_amount)}</span></div>
      ${receipt.note ? `<div class="receipt-divider"></div><div>Catatan: ${escapeHtml(receipt.note)}</div>` : ''}
      <div class="receipt-divider"></div>
      <div class="receipt-center">Terima kasih atas kunjungan Anda</div>
    `;
    receiptModal.classList.remove('hidden');
  };

  checkoutBtn.addEventListener('click', async () => {
    clearError();
    if (cart.size === 0) return;

    checkoutBtn.disabled = true;
    checkoutBtn.textContent = 'Memproses...';

    const payload = {
      csrf_token: csrfToken,
      payment_method: paymentMethodEl.value,
      paid_amount: Number(paidAmountEl.value) || 0,
      note: txNoteEl.value.trim(),
      items: Array.from(cart.values()).map((it) => ({
        product_id: it.id,
        qty: it.qty,
      })),
    };

    try {
      const res = await fetch('api/checkout.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        showError(data.message || 'Gagal memproses transaksi.');
        checkoutBtn.textContent = 'Proses Pembayaran';
        updateChangeAndButton();
        return;
      }

      // Perbarui stok lokal pada tampilan tanpa perlu reload langsung
      data.receipt.items.forEach((vi) => {
        const tile = tiles.find((t) => Number(t.dataset.id) === Number(vi.product_id));
        if (tile) {
          tile.dataset.stock = String(vi.remaining_stock);
          const stockEl = tile.querySelector('.tile-stock');
          if (stockEl) {
            stockEl.textContent = `Stok: ${vi.remaining_stock}`;
            stockEl.classList.toggle('low', vi.remaining_stock <= 5);
          }
          if (vi.remaining_stock <= 0) {
            tile.disabled = true;
            tile.classList.add('out-of-stock');
          }
        }
      });

      cart.clear();
      paidAmountEl.value = '0';
      txNoteEl.value = '';
      renderCart();
      checkoutBtn.textContent = 'Proses Pembayaran';
      renderReceipt(data.receipt);
    } catch (err) {
      showError('Tidak dapat terhubung ke server. Periksa koneksi Laragon.');
      checkoutBtn.textContent = 'Proses Pembayaran';
      updateChangeAndButton();
    }
  });

  printReceiptBtn.addEventListener('click', () => window.print());
  closeReceiptBtn.addEventListener('click', () => {
    receiptModal.classList.add('hidden');
    searchInput.focus();
  });
})();
