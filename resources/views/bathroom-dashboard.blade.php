<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Bathroom Monitoring</title>
    <style>
        :root { --bg:#f6f7fb; --surface:#fff; --text:#172033; --muted:#778197; --line:#e8ebf2; --accent:#4f46e5; }
        * { box-sizing:border-box; }
        body { margin:0; padding:34px 22px; background:var(--bg); color:var(--text); font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif; }
        .container { max-width:1040px; margin:0 auto; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap:18px; margin-bottom:34px; }
        h1 { margin:0; font-size:25px; letter-spacing:-.6px; }
        .subtitle { margin:6px 0 0; color:var(--muted); font-size:14px; }
        .connection { display:flex; align-items:center; gap:8px; color:var(--muted); font-size:12px; white-space:nowrap; }
        .dot { width:8px; height:8px; border-radius:50%; background:#f59e0b; }
        .dot.online { background:#16a34a; } .dot.offline { background:#dc2626; }
        .section-head { display:flex; align-items:center; justify-content:space-between; gap:14px; margin-bottom:16px; }
        h2 { margin:0; font-size:16px; font-weight:650; }
        .count { color:var(--muted); font-size:13px; margin-left:7px; font-weight:400; }
        .add-btn { border:0; border-radius:9px; padding:11px 15px; background:var(--accent); color:white; font-weight:600; font-size:13px; cursor:pointer; box-shadow:0 3px 8px #4f46e526; }
        .add-btn:hover { background:#4338ca; }
        .card-actions { display:flex; gap:7px; margin-top:12px; }
        .small-btn { border:1px solid var(--line); border-radius:7px; padding:6px 9px; background:#fff; color:#475569; font-size:11px; cursor:pointer; }
        .small-btn.danger { color:#b91c1c; border-color:#fecaca; }
        .small-btn:hover { background:#f8fafc; }
        .list { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        .bath-card { background:var(--surface); border:1px solid var(--line); border-radius:13px; padding:19px 20px; display:flex; justify-content:space-between; align-items:center; gap:16px; min-height:118px; box-shadow:0 2px 7px #17203305; }
        .bath-title { margin:0 0 7px; font-size:15px; font-weight:650; }
        .meta { color:var(--muted); font-size:12px; line-height:1.7; }
        .bath-id { display:inline-block; margin-top:6px; color:#98a1b2; font-size:11px; }
        .device-info { display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-top:8px; color:var(--muted); font-size:11px; }
        .battery { display:inline-flex; align-items:center; gap:5px; }
        .battery.low { color:#dc2626; font-weight:650; }
        .battery-track { width:20px; height:10px; border:1px solid currentColor; border-radius:3px; padding:1px; display:inline-flex; }
        .battery-fill { height:100%; border-radius:1px; background:currentColor; }
        .pill { flex-shrink:0; border-radius:999px; padding:7px 11px; font-size:11px; font-weight:700; letter-spacing:.2px; }
        .pill.vacant { color:#15803d; background:#eaf8ef; }
        .pill.occupied { color:#b91c1c; background:#fff0f0; }
        .pill.offline { color:#64748b; background:#eef1f5; }
        .empty,.error { grid-column:1/-1; padding:35px 20px; background:white; border:1px dashed #d8deea; border-radius:13px; text-align:center; color:var(--muted); font-size:13px; }
        .footer { margin-top:20px; color:#9aa3b2; font-size:11px; text-align:right; }
        .modal-backdrop { display:none; position:fixed; inset:0; padding:18px; background:#10182880; align-items:center; justify-content:center; z-index:10; }
        .modal-backdrop.show { display:flex; }
        .modal { width:100%; max-width:430px; background:white; border-radius:15px; padding:23px; box-shadow:0 18px 60px #0003; }
        .modal-head { display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; }
        .modal-head h3 { margin:0; font-size:17px; }
        .close { border:0; background:transparent; font-size:24px; color:#7b8495; cursor:pointer; }
        .field { margin-bottom:14px; }
        label { display:block; font-size:12px; font-weight:600; margin-bottom:7px; }
        input { width:100%; padding:11px 12px; border:1px solid #dfe3eb; border-radius:8px; font:inherit; font-size:13px; outline:none; }
        input:focus { border-color:var(--accent); box-shadow:0 0 0 3px #4f46e51a; }
        .modal-note { color:var(--muted); font-size:11px; line-height:1.5; margin:4px 0 17px; }
        .form-message { display:none; margin:0 0 14px; padding:10px 12px; border-radius:8px; font-size:12px; line-height:1.5; }
        .form-message.error { display:block; color:#b91c1c; background:#fff0f0; border:1px solid #fecaca; }
        .form-message.success { display:block; color:#166534; background:#effaf2; border:1px solid #bbf7d0; }
                .modal-actions { display:flex; justify-content:flex-end; gap:9px; }
        .cancel { border:1px solid var(--line); border-radius:8px; padding:10px 14px; background:white; color:#475569; cursor:pointer; }
        @media(max-width:650px) { body{padding:24px 15px}.list{grid-template-columns:1fr}.topbar{align-items:flex-start}.connection{font-size:0}.connection .dot{width:9px;height:9px}.bath-card{padding:17px}.section-head{align-items:center} }
    </style>
</head>
<body>
<div class="container">
    <header class="topbar">
        <div>
            <h1>Bathroom Monitoring</h1>
            <p class="subtitle">Status ketersediaan kamar mandi</p>
        </div>
        <div class="connection"><span class="dot" id="connectionDot"></span><span id="connectionText">Menghubungkan...</span></div>
    </header>

    <section>
        <div class="section-head">
            <h2>Daftar Kamar Mandi <span class="count" id="bathroomCount"></span></h2>
            <button class="add-btn" type="button" onclick="openModal()">＋ Tambah Kamar Mandi</button>
        </div>
        <div class="list" id="bathrooms"><div class="empty">Memuat daftar kamar mandi...</div></div>
        <div class="footer" id="updated">Menunggu pembaruan</div>
    </section>
</div>

<div class="modal-backdrop" id="addModal" onclick="backdropClose(event)">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-head"><h3 id="modalTitle">Tambah Kamar Mandi</h3><button class="close" type="button" onclick="closeModal()" aria-label="Tutup">×</button></div>
        <div id="formMessage" class="form-message" role="alert"></div>
        <form id="bathroomForm">
            <div class="field"><label for="bathName">Nama kamar mandi</label><input id="bathName" name="name" placeholder="Contoh: Kamar Mandi Lantai 1" required></div>
            <div class="field"><label for="bathLocation">Lokasi</label><input id="bathLocation" name="location" placeholder="Contoh: Lantai 1, Gedung A" required></div>
            <div class="field"><label for="deviceCode">ID perangkat (device code)</label><input id="deviceCode" name="device_code" placeholder="Contoh: ESP8266_BATHROOM_001" required></div>
            <p class="modal-note">Gunakan Device Code yang sama dengan firmware ESP. Semua perangkat memakai satu API Token global yang sama; token tidak dibuat ulang saat menambah kamar mandi.</p>
            <div class="modal-actions"><button class="cancel" type="button" onclick="closeModal()">Batal</button><button class="add-btn" id="saveBathroomButton" type="submit">Simpan</button></div>
        </form>
    </div>
</div>

<script>
const statusUrl = '/api/bathroom/status';
const bathroomsUrl = '/bathroom-monitor/bathrooms';
const OFFLINE_AFTER_MS = 90000;
let editingBathroomId = null;

function escapeHTML(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
}
function parseServerDate(value) {
    if (!value) return null;
    const normalized = String(value).replace(' ', 'T') + 'Z';
    const date = new Date(normalized);
    return Number.isNaN(date.getTime()) ? null : date;
}
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]').content;
}
function showFormMessage(message, type = 'error') {
    const box = document.getElementById('formMessage');
    box.textContent = message;
    box.className = 'form-message ' + type;
}
function resetFormMode() {
    editingBathroomId = null;
    document.getElementById('bathroomForm').reset();
    document.getElementById('modalTitle').textContent = 'Tambah Kamar Mandi';
    document.getElementById('saveBathroomButton').textContent = 'Simpan';
    document.getElementById('formMessage').className = 'form-message';
}
function openModal() {
    resetFormMode();
    document.getElementById('addModal').classList.add('show');
    document.getElementById('bathName').focus();
}
function openEditModal(item) {
    resetFormMode();
    editingBathroomId = item.id;
    document.getElementById('modalTitle').textContent = 'Edit Kamar Mandi';
    document.getElementById('saveBathroomButton').textContent = 'Simpan Perubahan';
    document.getElementById('bathName').value = item.name || '';
    document.getElementById('bathLocation').value = item.location || '';
    document.getElementById('deviceCode').value = item.device_code || '';
    document.getElementById('addModal').classList.add('show');
    document.getElementById('bathName').focus();
}
function closeModal() {
    document.getElementById('addModal').classList.remove('show');
    resetFormMode();
}
function backdropClose(event) { if (event.target.id === 'addModal') closeModal(); }
document.addEventListener('keydown', event => { if (event.key === 'Escape') closeModal(); });

async function loadDashboard() {
    const list = document.getElementById('bathrooms');
    try {
        const response = await fetch(statusUrl, {headers:{'Accept':'application/json'}, cache:'no-store'});
        if (!response.ok) throw new Error('API status: ' + response.status);
        const result = await response.json();
        const bathrooms = result.data || [];
        list.innerHTML = '';
        document.getElementById('bathroomCount').textContent = bathrooms.length ? `(${bathrooms.length})` : '';

        if (!bathrooms.length) {
            list.innerHTML = '<div class="empty">Belum ada kamar mandi. Klik “Tambah Kamar Mandi” untuk mulai menambahkan.</div>';
        }

        bathrooms.forEach(item => {
            const lastSeen = parseServerDate(item.last_seen_at);
            const isOnline = !!lastSeen && (Date.now() - lastSeen.getTime()) < OFFLINE_AFTER_MS;
            const state = isOnline ? item.occupancy_status : 'offline';
            const statusText = state === 'occupied' ? 'DIGUNAKAN' : state === 'vacant' ? 'TERSEDIA' : 'OFFLINE';
            const statusClass = state === 'occupied' ? 'occupied' : state === 'vacant' ? 'vacant' : 'offline';
            const card = document.createElement('article');
            card.className = 'bath-card';
            card.innerHTML = `
                <div>
                    <h3 class="bath-title">${escapeHTML(item.name || 'Kamar Mandi')}</h3>
                    <div class="meta">${escapeHTML(item.location || 'Lokasi belum diatur')}</div>
                    <div class="bath-id">Room ID: ${escapeHTML(item.id)} · Device: ${escapeHTML(item.device_code || '—')}</div>
                    <div class="device-info">
                        <span class="battery ${item.battery_percent !== null && item.battery_percent !== undefined && Number(item.battery_percent) <= 20 ? 'low' : ''}">
                            <span class="battery-track"><span class="battery-fill" style="width:${Math.max(0, Math.min(100, Number(item.battery_percent) || 0))}%"></span></span>
                            Baterai: ${item.battery_percent !== null && item.battery_percent !== undefined ? `${escapeHTML(item.battery_percent)}%` : '—'}
                        </span>
                    </div>
                    <div class="card-actions">
                        <button class="small-btn" type="button" data-action="edit" data-id="${escapeHTML(item.id)}">Edit</button>
                        <button class="small-btn danger" type="button" data-action="delete" data-id="${escapeHTML(item.id)}" data-name="${escapeHTML(item.name || 'Kamar mandi')}">Hapus</button>
                    </div>
                </div>
                <span class="pill ${statusClass}">${statusText}</span>
            `;
            // Simpan data yang diperlukan tombol edit tanpa membangun ulang request.
            card.querySelector('[data-action="edit"]')._bathroom = item;
            list.appendChild(card);
        });
        document.getElementById('connectionText').textContent = 'Terhubung';
        document.getElementById('connectionDot').className = 'dot online';
        document.getElementById('updated').textContent = 'Diperbarui ' + new Date().toLocaleTimeString('id-ID');
    } catch (error) {
        document.getElementById('connectionText').textContent = 'Tidak terhubung';
        document.getElementById('connectionDot').className = 'dot offline';
        if (!list.children.length || list.querySelector('.empty')) list.innerHTML = '<div class="error">Tidak dapat mengambil data kamar mandi. Periksa koneksi server.</div>';
        console.error(error);
    }
}

document.getElementById('bathrooms').addEventListener('click', async event => {
    const button = event.target.closest('button[data-action]');
    if (!button) return;

    const action = button.dataset.action;
    const id = button.dataset.id;

    if (action === 'edit') {
        openEditModal(button._bathroom);
        return;
    }

    if (action === 'delete') {
        const roomName = button.dataset.name || 'kamar mandi ini';
        if (!confirm(`Hapus ${roomName}? Data perangkat yang terhubung juga akan dihapus. Tindakan ini tidak dapat dibatalkan.`)) return;

        button.disabled = true;
        try {
            const response = await fetch(`${bathroomsUrl}/${encodeURIComponent(id)}`, {
                method: 'DELETE',
                headers: {'Accept':'application/json', 'X-CSRF-TOKEN':csrfToken()}
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Gagal menghapus kamar mandi.');
            await loadDashboard();
        } catch (error) {
            alert(error.message || 'Terjadi kesalahan saat menghapus kamar mandi.');
            button.disabled = false;
        }
    }
});

document.getElementById('bathroomForm').addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    const submitButton = document.getElementById('saveBathroomButton');
    const payload = Object.fromEntries(new FormData(form).entries());
    const isEdit = editingBathroomId !== null;
    const url = isEdit ? `${bathroomsUrl}/${encodeURIComponent(editingBathroomId)}` : bathroomsUrl;

    submitButton.disabled = true;
    submitButton.textContent = isEdit ? 'Memperbarui...' : 'Menyimpan...';
    document.getElementById('formMessage').className = 'form-message';

    try {
        const response = await fetch(url, {
            method: isEdit ? 'PUT' : 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken()
            },
            body: JSON.stringify(payload)
        });
        const result = await response.json();

        if (!response.ok) {
            const errors = result.errors ? Object.values(result.errors).flat().join(' ') : (result.message || 'Gagal menyimpan data kamar mandi.');
            throw new Error(errors);
        }

        closeModal();
        await loadDashboard();
        if (!isEdit) alert('Kamar mandi berhasil ditambahkan. Gunakan API Token global yang sama pada ESP; tidak ada token baru yang dibuat.');
    } catch (error) {
        showFormMessage(error.message || 'Terjadi kesalahan saat menyimpan data.', 'error');
    } finally {
        submitButton.disabled = false;
        submitButton.textContent = editingBathroomId !== null ? 'Simpan Perubahan' : 'Simpan';
    }
});

loadDashboard();
setInterval(loadDashboard, 5000);
</script>
</body>
</html>
