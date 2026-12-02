<?php require __DIR__ . '/../layout/header.php'; ?>

<div class="ws-auth-card">
  <div style="display:flex;justify-content:center;margin-bottom:18px;">
    <img src="<?= BASE_URL ?>/assets/logo-warkop-mk.png" alt="Logo WARKOP MK" style="height:96px;width:auto;display:block;object-fit:contain;">
  </div>

  <h2 style="font-size:20px;font-weight:800;margin:0 0 4px;">Masuk ke Kasir Warkop</h2>
  <p style="font-size:13px;color:#6b7280;margin:0 0 22px;">Catat pesanan kopi, indomie, gorengan, terima bayar &amp; cetak struk pelanggan.</p>

  <form method="post" id="wsLoginForm">
    <input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>">

    <div style="margin-bottom:14px;">
      <label class="ws-form-label" for="loginEmail">Email</label>
      <input type="email" id="loginEmail" name="email" class="ws-input" placeholder="user@warkop.local" required autofocus>
    </div>

    <div style="margin-bottom:18px;">
      <label class="ws-form-label" for="loginPassword">Password</label>
      <input type="password" id="loginPassword" name="password" class="ws-input" placeholder="Masukkan password" required>
    </div>

    <button type="submit" class="ws-cta-full">Masuk ke Kasir</button>
  </form>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
