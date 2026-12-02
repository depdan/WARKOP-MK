<?php
declare(strict_types=1);

class OrderController
{
    public static function checkout(): void
    {
        requireLogin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/');
        }

        verifyCsrf();

        try {
            $items = $_POST['items'] ?? [];
            if (!is_array($items)) {
                throw new InvalidArgumentException('Daftar menu pesanan tidak valid.');
            }

            $result = OrderModel::checkout($items, [
                'customer_name' => $_POST['customer_name'] ?? '',
                'table_no' => $_POST['table_no'] ?? '',
                'order_type' => $_POST['order_type'] ?? 'Dine In',
                'payment_method' => $_POST['payment_method'] ?? 'Tunai',
                'order_status' => $_POST['order_status'] ?? 'PAID',
                'discount' => parseMoneyInput($_POST['discount'] ?? 0),
                'cash_paid' => parseMoneyInput($_POST['cash_paid'] ?? 0),
                'note' => $_POST['note'] ?? '',
            ], (int)user()['id']);

            if ($result['status'] === 'OPEN') {
                flash('success', "Bill #{$result['order_code']} ({$result['table_no']}) disimpan sebagai Belum Bayar (" . formatRp($result['total_amount']) . ").");
                redirect(BASE_URL . '/');
            }

            $msg = "Pesanan #{$result['order_code']} lunas (" . formatRp($result['total_amount']) . " via {$result['payment_method']})";
            if ($result['change_amount'] > 0) {
                $msg .= ' · Kembalian ' . formatRp($result['change_amount']);
            }
            flash('success', $msg);
            redirect(BASE_URL . '/?page=dashboard&receipt=' . (int)$result['id']);
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
            redirect(BASE_URL . '/?page=dashboard');
        }
    }

    public static function payBill(): void
    {
        requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/');
        }
        verifyCsrf();

        try {
            $id = (int)($_POST['order_id'] ?? 0);
            $method = (string)($_POST['payment_method'] ?? 'Tunai');
            $cashPaid = parseMoneyInput($_POST['cash_paid'] ?? 0);

            $res = OrderModel::payOpenOrder($id, $method, $cashPaid, (int)user()['id']);
            $msg = "Tagihan #{$res['order_code']} berhasil dilunasi ({$res['payment_method']})";
            if ($res['change_amount'] > 0) {
                $msg .= ' · Kembalian ' . formatRp($res['change_amount']);
            }
            flash('success', $msg);
            redirect(BASE_URL . '/?page=dashboard&receipt=' . (int)$res['id']);
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
            redirect(BASE_URL . '/?page=dashboard');
        }
    }

    public static function voidOrder(): void
    {
        requireRole('admin');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/?page=sales-report');
        }
        verifyCsrf();

        try {
            $id = (int)($_POST['order_id'] ?? 0);
            OrderModel::voidOrder($id, (int)user()['id']);
            flash('success', 'Transaksi berhasil dibatalkan (VOID) dan stok porsi telah dikembalikan.');
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }

        $back = ($_POST['redirect_to'] ?? '') === 'history' ? '/?page=history' : '/?page=sales-report';
        redirect(BASE_URL . $back);
    }

    public static function receipt(): void
    {
        requireLogin();
        $id = (int)($_GET['id'] ?? 0);
        $order = OrderModel::findOrder($id);
        if (!$order) {
            flash('danger', 'Struk pesanan tidak ditemukan.');
            redirect(BASE_URL . '/?page=history');
        }
        require __DIR__ . '/../views/receipt.php';
    }

    public static function salesReport(): void
    {
        requireRole('admin');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? '';
            try {
                if ($action === 'add_expense') {
                    ExpenseModel::create([
                        'expense_date' => $_POST['expense_date'] ?? date('Y-m-d'),
                        'category' => $_POST['category'] ?? 'Operasional',
                        'description' => $_POST['description'] ?? '',
                        'amount' => parseMoneyInput($_POST['amount'] ?? 0),
                    ], (int)user()['id']);
                    flash('success', 'Pengeluaran kas berhasil dicatat.');
                } elseif ($action === 'delete_expense') {
                    ExpenseModel::delete((int)($_POST['id'] ?? 0), (int)user()['id']);
                    flash('success', 'Catatan pengeluaran dihapus.');
                }
            } catch (Throwable $e) {
                flash('danger', $e->getMessage());
            }
            redirect(BASE_URL . '/?page=sales-report');
        }

        $start = trim($_GET['start'] ?? '');
        $range = trim($_GET['range'] ?? '');
        $rangeMap = [
            '1m' => ['label' => 'Bulan Ini', 'offset' => '0 months'],
            '2m' => ['label' => '2 Bulan Terakhir', 'offset' => '-1 month'],
            '3m' => ['label' => '3 Bulan Terakhir', 'offset' => '-2 months'],
            '6m' => ['label' => '6 Bulan Terakhir', 'offset' => '-5 months'],
            '12m' => ['label' => '12 Bulan Terakhir', 'offset' => '-11 months'],
        ];

        $start = trim($_GET['start'] ?? '');
        $end = trim($_GET['end'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            $start = null;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            $end = null;
        }

        if ($range !== '' && isset($rangeMap[$range])) {
            $start = date('Y-m-01', strtotime($rangeMap[$range]['offset']));
            $end = date('Y-m-d');
            $rangeLabel = $rangeMap[$range]['label'] . " ({$start} s/d {$end})";
        } elseif ($start || $end) {
            $rangeLabel = ($start ?: 'Awal') . ' s/d ' . ($end ?: 'Sekarang');
        } else {
            $rangeLabel = 'Semua Periode';
        }

        $dailyReport = OrderModel::dailySalesReport($start, $end);
        $menuReport = OrderModel::menuSalesReport($start, $end);
        $summary = OrderModel::todaySummary();
        $expenses = ExpenseModel::all($start, $end);

        $exportType = $_GET['export'] ?? '';
        if ($exportType === 'excel' || $exportType === 'csv') {
            self::exportExcelReport($rangeLabel, $summary, $dailyReport, $menuReport, $expenses);
        }

        $todayOrders = OrderModel::todayOrders();
        $recentOrders = OrderModel::recentOrders(200);
        $auditLogs = OrderModel::recentAuditLogs(80);
        require __DIR__ . '/../views/sales_report.php';
    }

    private static function exportExcelReport(
        string $rangeLabel,
        array $summary,
        array $dailyReport,
        array $menuReport,
        array $expenses
    ): never {
        $filename = 'laporan_warkop_mk_' . date('Ymd_His') . '.xls';
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $periodTx = array_sum(array_map(fn($d) => (int)$d['order_count'], $dailyReport));
        $periodOmzet = array_sum(array_map(fn($d) => (float)$d['revenue'], $dailyReport));
        $periodExp = array_sum(array_map(fn($d) => (float)$d['expense'], $dailyReport));
        $periodNet = $periodOmzet - $periodExp;

        $numStyle = 'mso-number-format:"\#\,\#\#0";text-align:right;';
        $thStyle = 'background:#1e3a8a;color:#ffffff;font-weight:bold;padding:7px 10px;border:1px solid #cbd5e1;';
        $tdStyle = 'padding:6px 10px;border:1px solid #cbd5e1;';
        $totStyle = 'background:#eff6ff;font-weight:bold;padding:7px 10px;border:1px solid #93c5fd;';

        echo "\xEF\xBB\xBF";
        echo '<html><head><meta charset="UTF-8"><style>body{font-family:Calibri,Arial,sans-serif;font-size:11pt;}table{border-collapse:collapse;margin-bottom:20px;}</style></head><body>';
        echo '<h2 style="margin:0 0 4px;">LAPORAN PENJUALAN &amp; PEMBUKUAN — WARKOP MK</h2>';
        echo '<p style="margin:0 0 14px;color:#475569;">Periode: <strong>' . e($rangeLabel) . '</strong> | Dicetak: ' . date('d/m/Y H:i') . '</p>';

        // Tabel 1: Ringkasan Omzet & Keuangan
        echo '<h3>1. Ringkasan Omzet &amp; Kas</h3><table>';
        echo '<tr><th style="' . $thStyle . '">Indikator</th><th style="' . $thStyle . '">Nilai</th></tr>';
        $kpis = [
            ['Order Hari Ini', (int)($summary['orders_today'] ?? 0)],
            ['Omzet Hari Ini (Rp)', (float)($summary['revenue_today'] ?? 0)],
            ['Pengeluaran Hari Ini (Rp)', (float)($summary['expenses_today'] ?? 0)],
            ['Jumlah Transaksi Periode', $periodTx],
            ['Total Omzet Periode (Rp)', $periodOmzet],
            ['Total Pengeluaran Periode (Rp)', $periodExp],
            ['Kas Bersih Periode (Rp)', $periodNet],
            ['Total Omzet Keseluruhan (Rp)', (float)($summary['revenue_total'] ?? 0)],
        ];
        foreach ($kpis as [$label, $val]) {
            echo '<tr><td style="' . $tdStyle . '">' . e($label) . '</td><td style="' . $tdStyle . $numStyle . '">' . (float)$val . '</td></tr>';
        }
        echo '</table>';

        // Tabel 2: Rekap Penjualan Harian
        echo '<h3>2. Rekap Penjualan Harian</h3><table>';
        echo '<tr><th style="' . $thStyle . '">Tanggal</th><th style="' . $thStyle . '">Transaksi</th><th style="' . $thStyle . '">Item Terjual</th><th style="' . $thStyle . '">Omzet (Rp)</th><th style="' . $thStyle . '">Pengeluaran (Rp)</th><th style="' . $thStyle . '">Kas Bersih (Rp)</th></tr>';
        $sumQty = 0.0;
        foreach ($dailyReport as $d) {
            $sumQty += (float)$d['qty_sold'];
            echo '<tr>'
                . '<td style="' . $tdStyle . '">' . e((string)$d['sale_date']) . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (int)$d['order_count'] . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (float)$d['qty_sold'] . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (float)$d['revenue'] . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (float)$d['expense'] . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (float)$d['net_cash'] . '</td>'
                . '</tr>';
        }
        echo '<tr><td style="' . $totStyle . '">TOTAL</td><td style="' . $totStyle . $numStyle . '">' . $periodTx . '</td><td style="' . $totStyle . $numStyle . '">' . $sumQty . '</td><td style="' . $totStyle . $numStyle . '">' . $periodOmzet . '</td><td style="' . $totStyle . $numStyle . '">' . $periodExp . '</td><td style="' . $totStyle . $numStyle . '">' . $periodNet . '</td></tr>';
        echo '</table>';

        // Tabel 3: Rekap Menu & Laba
        echo '<h3>3. Rekap Penjualan per Menu</h3><table>';
        echo '<tr><th style="' . $thStyle . '">SKU</th><th style="' . $thStyle . '">Nama Menu</th><th style="' . $thStyle . '">Qty Terjual</th><th style="' . $thStyle . '">Omzet (Rp)</th><th style="' . $thStyle . '">Estimasi Modal (Rp)</th><th style="' . $thStyle . '">Estimasi Laba (Rp)</th></tr>';
        $mQty = 0.0; $mOmzet = 0.0; $mCost = 0.0; $mProfit = 0.0;
        foreach ($menuReport as $m) {
            $omz = (float)$m['omzet'];
            $cost = (float)$m['cost_total'];
            $prof = $omz - $cost;
            $mQty += (float)$m['qty_sold'];
            $mOmzet += $omz;
            $mCost += $cost;
            $mProfit += $prof;
            echo '<tr>'
                . '<td style="' . $tdStyle . '">' . e((string)$m['sku']) . '</td>'
                . '<td style="' . $tdStyle . '">' . e((string)$m['product_name']) . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (float)$m['qty_sold'] . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . $omz . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . $cost . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . $prof . '</td>'
                . '</tr>';
        }
        echo '<tr><td colspan="2" style="' . $totStyle . '">TOTAL</td><td style="' . $totStyle . $numStyle . '">' . $mQty . '</td><td style="' . $totStyle . $numStyle . '">' . $mOmzet . '</td><td style="' . $totStyle . $numStyle . '">' . $mCost . '</td><td style="' . $totStyle . $numStyle . '">' . $mProfit . '</td></tr>';
        echo '</table>';

        // Tabel 4: Pengeluaran Kas
        echo '<h3>4. Rincian Pengeluaran Kas</h3><table>';
        echo '<tr><th style="' . $thStyle . '">Tanggal</th><th style="' . $thStyle . '">Kategori</th><th style="' . $thStyle . '">Keterangan</th><th style="' . $thStyle . '">Nominal (Rp)</th></tr>';
        $eTot = 0.0;
        foreach ($expenses as $ex) {
            $eTot += (float)$ex['amount'];
            echo '<tr>'
                . '<td style="' . $tdStyle . '">' . e((string)$ex['expense_date']) . '</td>'
                . '<td style="' . $tdStyle . '">' . e((string)$ex['category']) . '</td>'
                . '<td style="' . $tdStyle . '">' . e((string)$ex['description']) . '</td>'
                . '<td style="' . $tdStyle . $numStyle . '">' . (float)$ex['amount'] . '</td>'
                . '</tr>';
        }
        echo '<tr><td colspan="3" style="' . $totStyle . '">TOTAL PENGELUARAN</td><td style="' . $totStyle . $numStyle . '">' . $eTot . '</td></tr>';
        echo '</table>';

        echo '</body></html>';
        exit;
    }
}
