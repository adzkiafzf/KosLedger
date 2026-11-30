import {
  getPayments,
  getPayment,
  getChainRecords,
  getChainRecord,
  verifyChainRecord,
  retryChainRecord,
} from '../../api/payments.js';
import { getBills, recordManualPayment } from '../../api/bills.js';
import { paymentsReport } from '../../api/reports.js';
import { apiError } from '../../api/client.js';
import { go } from '../../core/router.js';
import { pageHead, pill, avatar, ms, toast, modal, closeModal, mhead, kvs } from '../../components/ui.js';
import { statCard, dataTable, searchField } from '../../components/widgets.js';
import { errorView, loadingView } from '../../components/states.js';
import { esc, tgl, rp, initials } from '../../utils/format.js';

const SEPOLIA_EXPLORER = 'https://sepolia.etherscan.io/tx/';

const head = () =>
  pageHead({
    eyebrow: 'AUDIT TRAIL & KAS MASUK',
    txt: 1,
    dot: 1,
    title: 'Manajemen Pembayaran',
    sub: 'Verifikasi arus setoran sewa kos, pelunasan manual, dan audit rekaman blockchain Sepolia.',
    acts: `<button class="btn p" id="btn-catat-manual">${ms('point_of_sale')}Catat Pembayaran Manual</button>`,
  });

function paymentStatusPill(status) {
  const map = {
    success: { label: 'Lunas', cls: 'ok dot' },
    pending: { label: 'Menunggu', cls: 'warn dot' },
    failed: { label: 'Gagal', cls: 'err dot' },
    expired: { label: 'Kedaluwarsa', cls: 'err dot' },
  };
  const st = map[status] || { label: status, cls: '' };
  return pill(st.label, st.cls);
}

function chainStatusPill(status) {
  if (status === 'recorded') {
    return `<span class="pill mint">${ms('verified')}Tercatat On-Chain</span>`;
  }
  if (status === 'pending') {
    return `<span class="pill warn">${ms('hourglass_top')}Antrean Sync</span>`;
  }
  if (status === 'failed') {
    return `<span class="pill err">${ms('error')}Gagal On-Chain</span>`;
  }
  return `<span class="pill" style="color:var(--muted)">Belum Dicatat</span>`;
}

function paymentRows(payments, chainMap) {
  return payments.map((p) => {
    const chain = chainMap.get(p.id) || p.chain_record || p.chainRecord || null;
    const orderId = p.provider_order_id || `PAY-${p.id}`;
    const penghuni = esc(p.bill?.occupancy?.user?.name || 'Penghuni');
    const metode = p.method === 'manual' ? 'Kas Tunai (Manual)' : esc(p.payment_type ? p.payment_type.toUpperCase() : 'Gateway Midtrans');
    const statusVal = p.status;

    return [
      `<b class="mono" style="font-size:12px">${esc(orderId)}</b><small style="color:var(--muted);display:block">${tgl(p.paid_at || p.created_at)}</small>`,
      `<div class="cell">
        ${avatar(esc(initials(penghuni)))}
        <span><b>${penghuni}</b><small>Tagihan #${p.bill_id}</small></span>
      </div>`,
      `<span class="chip">${ms(p.method === 'manual' ? 'payments' : 'account_balance_wallet')} ${metode}</span>`,
      `<span class="num pos">+${rp(p.amount)}</span>`,
      `<span data-status-val="${statusVal}">${paymentStatusPill(p.status)}</span>`,
      `<span>${chainStatusPill(chain?.chain_status)}</span>`,
      `<div class="acts" style="justify-content:flex-end">
        <button class="btn sm s" data-payment-detail="${p.id}" aria-label="Lihat detail pembayaran">${ms('visibility')} Detail</button>
      </div>`,
    ];
  });
}

function paymentDetailModal(p) {
  const chain = p.chain_record || p.chainRecord || null;
  const orderId = p.provider_order_id || `PAY-${p.id}`;
  const penghuni = esc(p.bill?.occupancy?.user?.name || 'Penghuni');
  const recorder = p.recorder?.name ? esc(p.recorder.name) : p.method === 'manual' ? 'Bendahara' : 'Webhook Gateway';
  const metode = p.method === 'manual' ? 'Penerimaan Tunai Langsung' : `Gateway Online (${esc(p.payment_type || 'Digital')})`;

  const chainHtml = chain
    ? `<div class="note" style="display:block;margin-top:16px;background:var(--c1)">
        <div class="ctr" style="margin-bottom:8px">
          <b style="display:flex;gap:6px;align-items:center;font-size:13px">${ms('hub')}Integritas Blockchain Sepolia</b>
          ${chainStatusPill(chain.chain_status)}
        </div>
        <div class="kvs" style="margin:8px 0">
          <div class="kv"><span>Jaringan</span><b>Ethereum Sepolia Testnet</b></div>
          <div class="kv"><span>Payload Hash</span><span class="mono" style="font-size:11px;word-break:break-all">${esc(chain.payload_hash || '-')}</span></div>
          <div class="kv"><span>Tx Hash (TXID)</span>
            ${chain.tx_hash
              ? `<a href="${SEPOLIA_EXPLORER}${esc(chain.tx_hash)}" target="_blank" rel="noopener" class="mono" style="font-size:11px;word-break:break-all;color:var(--primary-d)">${esc(chain.tx_hash)} ${ms('open_in_new')}</a>`
              : `<small style="color:var(--muted)">${chain.chain_status === 'pending' ? 'Menunggu konfirmasi blok...' : 'Belum tersedia'}</small>`
            }
          </div>
          <div class="kv"><span>Waktu Dicatat</span><b>${chain.recorded_at ? tgl(chain.recorded_at) : '–'}</b></div>
          ${chain.chain_status === 'failed' && chain.error_message ? `<div class="kv"><span style="color:var(--err)">Pesan Kendala</span><b style="color:var(--err)">${esc(chain.error_message)}</b></div>` : ''}
        </div>
        <div class="acts" style="margin-top:10px" id="chain-action-area">
          ${chain.chain_status === 'recorded'
              ? `<button class="btn s sm" id="btn-verify-hash" data-pid="${p.id}">${ms('approval')}Verifikasi Integritas Hash</button>`
              : ''
          }
          ${
            chain.chain_status === 'pending'
              ? `<button class="btn s sm" id="btn-refresh-chain-b" data-pid="${p.id}">${ms('refresh')}Refresh Status</button>`
              : ''
          }
          ${
            (chain.chain_status === 'failed' || chain.chain_status === 'not_submitted') && p.status === 'success'
              ? `<button class="btn p sm" id="btn-retry-chain" data-pid="${p.id}">${ms('refresh')}Coba Catat Ulang</button>`
              : ''
          }
        </div>
        <div id="verify-result-box" style="margin-top:10px"></div>
      </div>`
    : (p.status === 'success'
        ? `<div class="note" style="display:block;margin-top:16px;background:var(--c1)">
            <div class="ctr" style="margin-bottom:8px">
              <b style="display:flex;gap:6px;align-items:center;font-size:13px">${ms('hub')}Pencatatan Blockchain Sepolia</b>
              <span class="pill" style="color:var(--muted)">Belum Dicatat</span>
            </div>
            <p style="font-size:12px;color:var(--muted);margin:0 0 10px">Pembayaran ini belum dicatat ke blockchain. Tekan tombol di bawah untuk memulai pencatatan hash.</p>
            <div class="acts" id="chain-action-area">
              <button class="btn p sm" id="btn-record-chain" data-pid="${p.id}">${ms('add_circle')}Catat ke Blockchain</button>
            </div>
          </div>`
        : `<div class="note" style="margin-top:16px;background:var(--c1)">
            ${ms('info')}
            <span style="font-size:12px;color:var(--muted)">
              Pencatatan hash blockchain akan tersedia setelah pembayaran berstatus lunas.
            </span>
          </div>`);

  return `
    ${mhead(`Pembayaran ${orderId}`, `${penghuni} • Nominal ${rp(p.amount)}`, 'payments')}
    <div class="mb">
      <div class="ctr" style="margin-bottom:14px;gap:10px;flex-wrap:wrap">
        <div>
          <span class="lbl" style="font-size:11px">STATUS PEMBAYARAN</span><br>
          ${paymentStatusPill(p.status)}
        </div>
        <div style="text-align:right">
          <span class="lbl" style="font-size:11px">STATUS LEDGER BLOCKCHAIN</span><br>
          ${chainStatusPill(chain?.chain_status)}
        </div>
      </div>

      ${kvs([
        ['ID Referensi', `<span class="mono">${orderId}</span>`],
        ['Nama Penghuni', penghuni],
        ['Waktu Setoran', p.paid_at ? tgl(p.paid_at) : 'Belum selesai'],
        ['Kanal Pembayaran', metode],
        ['Dicatat Oleh', recorder],
        ['Catatan Transaksi', esc(p.note || '–')],
        ['Total Nominal Sah', `<b style="font-size:17px;color:var(--primary-d)">+${rp(p.amount)}</b>`],
      ])}

      ${chainHtml}
    </div>
    <footer class="mf2">
      <button class="btn p" data-act="close">Tutup</button>
    </footer>`;
}

let _chainPollTimer = null;

function stopChainPoll() {
  if (_chainPollTimer) { clearInterval(_chainPollTimer); _chainPollTimer = null; }
}

function updateChainList(paymentId, record, chainMap) {
  const numericId = Number(paymentId);
  chainMap.delete(numericId);
  chainMap.delete(String(numericId));
  chainMap.set(numericId, record);
  const row = document.querySelector(`[data-payment-detail="${paymentId}"]`)?.closest('tr');
  if (row?.children[5]) row.children[5].innerHTML = chainStatusPill(record.chain_status);

  const records = Array.from(chainMap.values());
  const recordedCount = records.filter((item) => item.chain_status === 'recorded').length;
  const pendingCount = records.filter((item) => item.chain_status === 'pending').length;
  const recordedEl = document.getElementById('recorded-chain-count');
  const pendingEl = document.getElementById('pending-chain-count');
  const recordedSummaryEl = document.getElementById('recorded-chain-count-summary');
  if (recordedEl) recordedEl.textContent = String(recordedCount);
  if (pendingEl) pendingEl.textContent = String(pendingCount);
  if (recordedSummaryEl) recordedSummaryEl.textContent = String(recordedCount);
}

function startChainPoll(paymentId, chainMap) {
  stopChainPoll();
  let inFlight = false;
  let pollErrorLogged = false;
  _chainPollTimer = setInterval(async () => {
    const activeModal = document.getElementById('modal');
    if (!activeModal || activeModal.dataset.modalKey !== `payment:${paymentId}`) {
      stopChainPoll();
      return;
    }
    if (inFlight) return;
    inFlight = true;
    try {
      const rec = await getChainRecord(paymentId);
      if (document.getElementById('modal')?.dataset.modalKey !== `payment:${paymentId}`) {
        stopChainPoll();
        return;
      }
      if (rec.chain_status === 'recorded' || rec.chain_status === 'failed') {
        stopChainPoll();
        updateChainList(paymentId, rec, chainMap);
        const fresh = await getPayment(paymentId);
        if (document.getElementById('modal')?.dataset.modalKey !== `payment:${paymentId}`) return;
        fresh.chain_record = rec;
        modal(paymentDetailModal(fresh), { key: `payment:${paymentId}`, onClose: stopChainPoll });
        attachBendaharaModalListeners(paymentId, chainMap);
      }
    } catch (err) {
      if (!pollErrorLogged) {
        console.warn('[WARN] Gagal memperbarui status blockchain:', err);
        pollErrorLogged = true;
      }
    } finally {
      inFlight = false;
    }
  }, 3000);
}

function attachBendaharaModalListeners(id, chainMap) {
  const refreshBtn = document.getElementById('btn-refresh-chain-b');
  if (refreshBtn) startChainPoll(id, chainMap);

  document.getElementById('btn-verify-hash')?.addEventListener('click', async () => {
    const btn = document.getElementById('btn-verify-hash');
    const box = document.getElementById('verify-result-box');
    btn.disabled = true;
    btn.innerHTML = '<span class="spin"></span>Memverifikasi…';

    try {
      const res = await verifyChainRecord(id);
      const match = res.data?.match;
      box.innerHTML = `
        <div class="note ${match ? '' : 'err2'}" style="margin:0;font-size:12px">
          ${ms(match ? 'check_circle' : 'error')}
          <span><b>${match ? 'Hash Cocok (Valid)' : 'Hash Tidak Cocok'}</b><br>${esc(res.message)}</span>
        </div>`;
    } catch (err) {
      box.innerHTML = `
        <div class="note err2" style="margin:0;font-size:12px">
          ${ms('error')}
          <span>${esc(apiError(err))}</span>
        </div>`;
    } finally {
      btn.disabled = false;
      btn.innerHTML = `${ms('approval')}Verifikasi Integritas Hash`;
    }
  });

  document.getElementById('btn-retry-chain')?.addEventListener('click', async () => {
    const btn = document.getElementById('btn-retry-chain');
    btn.disabled = true;
    btn.innerHTML = '<span class="spin"></span>Menjadwalkan pencatatan ulang...';
    try {
      const retryRes = await retryChainRecord(id);
      toast('Pencatatan ulang ke blockchain berhasil dijadwalkan. Status akan diperbarui otomatis.', 'ok');
      // Gunakan data dari respons retry jika tersedia, fallback ke getChainRecord
      let updated = retryRes?.data || null;
      if (!updated || !updated.chain_status) {
        try { updated = await getChainRecord(id); } catch { updated = null; }
      }
      if (updated) updateChainList(id, updated, chainMap);
      const freshPayment = await getPayment(id);
      if (document.getElementById('modal')?.dataset.modalKey !== `payment:${id}`) return;
      if (updated) freshPayment.chain_record = updated;
      modal(paymentDetailModal(freshPayment), { key: `payment:${id}`, onClose: stopChainPoll });
      attachBendaharaModalListeners(id, chainMap);
    } catch (err) {
      console.error('[ERROR] Retry pencatatan blockchain gagal:', err);
      const errMsg = apiError(err) || 'Pencatatan ulang gagal diproses.';
      toast(errMsg, 'err');
      try {
        const updated = await getChainRecord(id);
        updateChainList(id, updated, chainMap);
        const freshPayment = await getPayment(id);
        if (document.getElementById('modal')?.dataset.modalKey !== `payment:${id}`) return;
        freshPayment.chain_record = updated;
        modal(paymentDetailModal(freshPayment), { key: `payment:${id}`, onClose: stopChainPoll });
        attachBendaharaModalListeners(id, chainMap);
      } catch (refreshError) {
        console.error('[ERROR] Gagal memuat ulang status blockchain:', refreshError);
        btn.disabled = false;
        btn.innerHTML = `${ms('refresh')}Coba Catat Ulang`;
      }
    }
  });

  document.getElementById('btn-record-chain')?.addEventListener('click', async () => {
    const btn = document.getElementById('btn-record-chain');
    btn.disabled = true;
    btn.innerHTML = '<span class="spin"></span>Menjadwalkan pencatatan...';
    try {
      const retryRes = await retryChainRecord(id);
      toast('Pencatatan hash ke blockchain berhasil dijadwalkan. Status akan diperbarui otomatis.', 'ok');
      // Gunakan data dari respons retry jika tersedia
      let updated = retryRes?.data || null;
      if (!updated || !updated.chain_status) {
        try { updated = await getChainRecord(id); } catch { updated = null; }
      }
      if (updated) updateChainList(id, updated, chainMap);
      const freshPayment = await getPayment(id);
      if (document.getElementById('modal')?.dataset.modalKey !== `payment:${id}`) return;
      if (updated) freshPayment.chain_record = updated;
      modal(paymentDetailModal(freshPayment), { key: `payment:${id}`, onClose: stopChainPoll });
      attachBendaharaModalListeners(id, chainMap);
    } catch (err) {
      console.error('[ERROR] Pencatatan blockchain gagal:', err);
      toast(apiError(err) || 'Pencatatan blockchain gagal diproses. Silakan coba beberapa saat lagi.', 'err');
      btn.disabled = false;
      btn.innerHTML = `${ms('add_circle')}Catat ke Blockchain`;
    }
  });

  document.getElementById('btn-refresh-chain-b')?.addEventListener('click', async () => {
    const btn = document.getElementById('btn-refresh-chain-b');
    btn.disabled = true;
    btn.innerHTML = '<span class="spin"></span>Memuat…';
    try {
      const updated = await getChainRecord(id);
      if (updated.chain_status === 'recorded' || updated.chain_status === 'failed') {
        stopChainPoll();
        updateChainList(id, updated, chainMap);
        const freshPayment = await getPayment(id);
        if (document.getElementById('modal')?.dataset.modalKey !== `payment:${id}`) return;
        freshPayment.chain_record = updated;
        modal(paymentDetailModal(freshPayment), { key: `payment:${id}`, onClose: stopChainPoll });
        attachBendaharaModalListeners(id, chainMap);
      } else {
        toast('Status blockchain masih pending. Coba lagi beberapa saat.', 'warn');
        btn.disabled = false;
        btn.innerHTML = `${ms('refresh')}Refresh Status`;
      }
    } catch (err) {
      toast(apiError(err) || 'Gagal memuat status blockchain.', 'err');
      btn.disabled = false;
      btn.innerHTML = `${ms('refresh')}Refresh Status`;
    }
  });
}

async function showPaymentDetail(id, chainMap) {
  stopChainPoll();
  modal(`
    ${mhead('Memuat Detail Pembayaran…', '', 'payments')}
    <div class="mb">${loadingView('Mengambil rincian transaksi dan audit blockchain…')}</div>
    <footer class="mf2"><button class="btn s" data-act="close">Batal</button></footer>
  `);

  try {
    const payment = await getPayment(id);
    modal(paymentDetailModal(payment), { key: `payment:${id}`, onClose: stopChainPoll });
    attachBendaharaModalListeners(id, chainMap);
  } catch (err) {
    modal(`
      ${mhead('Gagal Memuat Transaksi', '', 'error')}
      <div class="mb">${errorView(apiError(err))}</div>
      <footer class="mf2"><button class="btn p" data-act="close">Tutup</button></footer>
    `);
  }
}

async function openManualPaymentModal() {
  modal(`
    ${mhead('Memuat Tagihan…', '', 'point_of_sale')}
    <div class="mb">${loadingView('Mengambil daftar tagihan yang belum lunas…')}</div>
    <footer class="mf2"><button class="btn s" data-act="close">Batal</button></footer>
  `);

  let bills = [];
  try {
    const res = await getBills({ status: 'unpaid' });
    bills = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : [];
  } catch (err) {
    modal(`
      ${mhead('Gagal Memuat Tagihan', '', 'error')}
      <div class="mb">${errorView(apiError(err))}</div>
      <footer class="mf2"><button class="btn p" data-act="close">Tutup</button></footer>
    `);
    return;
  }

  const unpaid = bills.filter((b) => b.status === 'unpaid');
  if (!unpaid.length) {
    modal(`
      ${mhead('Tidak Ada Tagihan Belum Lunas', '', 'info')}
      <div class="mb"><p style="color:var(--muted);margin:0">Semua tagihan sudah lunas atau belum ada tagihan aktif.</p></div>
      <footer class="mf2"><button class="btn p" data-act="close">Tutup</button></footer>
    `);
    return;
  }

  const today = new Date().toISOString().split('T')[0];
  const billOptions = unpaid
    .map((b) => {
      const nama = esc(b.occupancy?.user?.name || 'Penghuni');
      const kamar = esc(b.occupancy?.room?.room_number || '-');
      return `<option value="${b.id}" data-amount="${b.total_amount}">${nama} — Kamar ${kamar} — ${rp(b.total_amount)}</option>`;
    })
    .join('');

  modal(`
    ${mhead('Catat Pembayaran Manual', 'Penerimaan tunai atau transfer langsung dari penghuni.', 'point_of_sale')}
    <form id="f-manual-pay" class="mb">
      <div class="note" style="margin-bottom:14px;background:var(--c1)">
        ${ms('info')}
        <span style="font-size:12px;color:var(--muted)">Gunakan ini saat penghuni menyetor tunai langsung atau transfer bank di luar gateway.</span>
      </div>
      <label class="mf">
        Pilih Tagihan <i>*</i>
        <select class="in" id="mp-bill" required>
          <option value="">Pilih tagihan yang akan dilunasi…</option>
          ${billOptions}
        </select>
      </label>
      <label class="mf" style="margin-top:12px">
        Nominal Diterima (Rp) <i>*</i>
        <input class="in" type="number" id="mp-amount" min="1" placeholder="Nominal yang diterima" required>
      </label>
      <label class="mf" style="margin-top:12px">
        Tanggal Pembayaran <i>*</i>
        <input class="in" type="date" id="mp-date" value="${today}" required>
      </label>
      <label class="mf" style="margin-top:12px">
        Catatan (Opsional)
        <input class="in" type="text" id="mp-note" placeholder="Contoh: Diterima tunai di kantor">
      </label>
    </form>
    <footer class="mf2">
      <button class="btn" data-act="close">Batal</button>
      <button class="btn p" id="btn-submit-manual">${ms('check')}Tandai Lunas</button>
    </footer>
  `);

  // Auto-fill nominal saat pilih tagihan
  document.getElementById('mp-bill')?.addEventListener('change', (e) => {
    const opt = e.target.selectedOptions[0];
    const amount = opt?.dataset?.amount;
    if (amount) document.getElementById('mp-amount').value = amount;
  });

  document.getElementById('btn-submit-manual')?.addEventListener('click', async () => {
    const billId = document.getElementById('mp-bill')?.value;
    const amount = Number(document.getElementById('mp-amount')?.value);
    const paidAt = document.getElementById('mp-date')?.value;
    const note = document.getElementById('mp-note')?.value;
    const btn = document.getElementById('btn-submit-manual');

    if (!billId) { toast('Pilih tagihan terlebih dahulu.', 'err'); return; }
    if (!amount || amount <= 0) { toast('Nominal harus lebih dari 0.', 'err'); return; }
    if (!paidAt) { toast('Tanggal pembayaran wajib diisi.', 'err'); return; }

    btn.disabled = true;
    btn.innerHTML = '<span class="spin"></span>Memproses…';

    try {
      await recordManualPayment(Number(billId), { amount, paid_at: paidAt, note: note || 'Pembayaran manual bendahara' });
      closeModal();
      toast('Pembayaran manual berhasil dicatat. Tagihan kini telah lunas.', 'ok');
      go('bendahara-pembayaran');
    } catch (err) {
      btn.disabled = false;
      btn.innerHTML = `${ms('check')}Tandai Lunas`;
      toast(apiError(err), 'err');
    }
  });
}

export default async function paymentsPage() {
  let payments = [];
  let summary = { total_success: 0, count_success: 0, count_pending: 0, count_failed: 0 };
  let chainRecords = [];

  // Payments wajib ada — kalau gagal tampilkan error
  try {
    const paysRes = await getPayments();
    payments = Array.isArray(paysRes?.data) ? paysRes.data : Array.isArray(paysRes) ? paysRes : [];
  } catch (err) {
    return {
      html: `
        ${head()}
        ${errorView(apiError(err))}
        <button class="btn s" id="retry-pays">${ms('refresh')}Coba lagi</button>`,
      after() {
        document.getElementById('retry-pays')?.addEventListener('click', () => go('bendahara-pembayaran'));
      },
    };
  }

  // Report & chain records load di background — tidak blokir render
  const [repRes, chainRes] = await Promise.all([
    paymentsReport().catch(() => null),
    getChainRecords().catch(() => null),
  ]);
  if (repRes?.summary) summary = repRes.summary;
  chainRecords = Array.isArray(chainRes?.data) ? chainRes.data : Array.isArray(chainRes) ? chainRes : [];
  if (Array.isArray(chainRes)) chainRecords = chainRes;

  const chainMap = new Map();
  chainRecords.forEach((c) => {
    if (c.payment_id) chainMap.set(c.payment_id, c);
  });

  const recordedChainCount = chainRecords.filter((c) => c.chain_status === 'recorded').length;
  const pendingChainCount = chainRecords.filter((c) => c.chain_status === 'pending').length;

  return {
    html: `
      ${head()}
      <div class="grid g4">
        ${statCard('Total Kas Masuk Terverifikasi', rp(summary.total_success), pill('Lunas Sah', 'ok'), 'payments')}
        ${statCard('Pembayaran Sukses', `${summary.count_success} Transaksi`, '<span class="chip" style="background:var(--c1)">Gateway & Manual</span>', 'task_alt')}
        ${statCard('Menunggu Verifikasi', `${summary.count_pending} Transaksi`, pill('Dalam Proses', summary.count_pending ? 'warn' : ''), 'schedule')}
        ${statCard('Ledger Immutability', `<span id="recorded-chain-count">${recordedChainCount}</span> On-Chain`, `<span style="font-size:12px;color:var(--muted)"><span id="pending-chain-count">${pendingChainCount}</span> antrean sync</span>`, 'shield')}
      </div>

      <div class="grid g21" style="align-items:start">
        <div class="card">
          <div class="ctr" style="margin-bottom:12px">
            <div>
              <h3>Jurnal Mutasi Pembayaran</h3>
              <p class="sub">Catatan transaksi pembayaran tagihan kos via payment gateway dan penerimaan tunai</p>
            </div>
            <span class="chip" style="background:var(--c1)">Total ${payments.length} Entri</span>
          </div>

          <div class="filter" style="margin-bottom:14px;flex-wrap:wrap;gap:12px">
            ${searchField('Cari order ID, nama penghuni, metode...', 'tb-payments')}
            <div class="tabs" id="pay-status-tabs">
              <button class="on" data-status="">Semua</button>
              <button data-status="success">Sukses</button>
              <button data-status="pending">Menunggu</button>
              <button data-status="failed">Gagal / Expired</button>
            </div>
          </div>

          ${dataTable(
            ['ID Order / Ref', 'Penghuni & Tagihan', 'Metode Bayar', '>Nominal', 'Status Bayar', 'Status Blockchain', '>Aksi'],
            paymentRows(payments, chainMap),
            {
              id: 'tb-payments',
              min: 880,
              emptyTitle: 'Belum ada transaksi pembayaran tercatat',
              emptyText: 'Seluruh pembayaran dari gateway atau penerimaan manual akan muncul di sini.',
              emptyIcon: 'payments',
            }
          )}
        </div>

        <div style="display:grid;gap:16px;min-width:0">
          <div class="card">
            <div class="ctr" style="margin-bottom:8px">
              <h3 style="font-size:18px">Validasi Status Ganda</h3>
              ${pill('Dual-State Protocol', '')}
            </div>
            <p class="sub" style="margin-bottom:12px">Sistem KosLedger memisahkan verifikasi pembayaran operasional kos dengan pencatatan hash di blockchain.</p>

            <div class="note" style="display:block;background:var(--c1);margin-bottom:10px">
              <div class="ctr"><span class="lbl" style="font-size:10px">TINGKAT 1: KEUANGAN KOS</span>${pill('Operasional', 'ok')}</div>
              <p style="margin:6px 0;font-size:12px">Pembayaran yang berstatus <b>Lunas</b> sah secara operasional perikatan sewa kos tanpa menunggu konfirmasi block Sepolia.</p>
            </div>

            <div class="note" style="display:block;background:var(--c2)">
              <div class="ctr"><span class="lbl" style="font-size:10px">TINGKAT 2: IMMUTABLE AUDIT</span>${pill('Sepolia Testnet', 'mint')}</div>
              <p style="margin:6px 0;font-size:12px">Hash payload SHA-256 dicatat ke smart contract Ethereum Sepolia sebagai bukti digital bebas manipulasi.</p>
              <div class="kv" style="margin-top:6px"><span>Tercatat Sepolia</span><b><span id="recorded-chain-count-summary">${recordedChainCount}</span> Transaksi</b></div>
            </div>
          </div>

          <div class="card">
            <h3 style="font-size:16px;margin-bottom:4px">Buku Kas & Pelaporan</h3>
            <p class="sub" style="margin-bottom:12px">Periksa laporan keuangan menyeluruh dan mutasi kas pengeluaran kos.</p>
            <div style="display:grid;gap:8px">
              <button class="btn s" data-go="bendahara-pengeluaran" style="width:100%">${ms('account_balance_wallet')}Manajemen Pengeluaran</button>
              <button class="btn s" data-go="bendahara-laporan" style="width:100%">${ms('bar_chart')}Laporan Keuangan</button>
            </div>
          </div>
        </div>
      </div>`,
    after() {
      // Event listener: Catat Pembayaran Manual
      document.getElementById('btn-catat-manual')?.addEventListener('click', openManualPaymentModal);

      // Event listener: Filter status tabs
      const tabs = document.querySelectorAll('#pay-status-tabs button');
      tabs.forEach((btn) => {
        btn.addEventListener('click', () => {
          tabs.forEach((b) => b.classList.remove('on'));
          btn.classList.add('on');
          const st = btn.dataset.status;
          document.querySelectorAll('#tb-payments tbody tr').forEach((tr) => {
            if (!st) {
              tr.hidden = false;
            } else if (st === 'failed') {
              const val = tr.querySelector('[data-status-val]')?.dataset?.statusVal;
              tr.hidden = val !== 'failed' && val !== 'expired';
            } else {
              const val = tr.querySelector('[data-status-val]')?.dataset?.statusVal;
              tr.hidden = val !== st;
            }
          });
        });
      });

      // Event listener: Detail pembayaran
      document.querySelectorAll('[data-payment-detail]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const id = btn.dataset.paymentDetail;
          if (id) showPaymentDetail(id, chainMap);
        });
      });
    },
  };
}
