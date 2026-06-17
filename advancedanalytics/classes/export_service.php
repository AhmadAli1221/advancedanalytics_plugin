<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class export_service {
    
    /**
     * Forces a CSV download to the browser using the provided array data.
     */
    public function export_csv(array $data, string $report_name): void {
        if (ob_get_length()) {
            ob_end_clean();
        }
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $report_name . '_' . date('Ymd_His') . '.csv"');
        
        echo "\xEF\xBB\xBF";
        
        $out = fopen('php://output', 'w');
        foreach ($data as $row) { 
            fputcsv($out, $row); 
        }
        fclose($out);
        
        exit;
    }

    /**
     * Forces a PDF download to the browser using Moodle's TCPDF library.
     */
    public function export_pdf(array $headers, array $data_rows, string $title, string $filename): void {
        global $CFG, $SITE;
        
        if (!file_exists($CFG->libdir . '/tcpdf/tcpdf.php')) {
            // TCPDF not found — fall back to CSV with an error notice
            error_log('local_advancedanalytics: TCPDF not found, falling back to CSV export');
            $this->export_csv(array_merge([$headers], $data_rows), $filename);
            return;
        }
        require_once($CFG->libdir . '/tcpdf/tcpdf.php');
        
        if (ob_get_length()) { ob_end_clean(); }
        
        $pdf = new \TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $pdf->SetCreator('Moodle Advanced Analytics');
        $pdf->SetAuthor($SITE->fullname);
        $pdf->SetTitle($title);
        $pdf->SetHeaderData('', 0, $SITE->fullname . ' — ' . $title, 'Generated: ' . date('Y-m-d H:i'));
        $pdf->setHeaderFont(['helvetica', '', 9]);
        $pdf->setFooterFont(['helvetica', '', 8]);
        $pdf->SetFooterData([100, 100, 100], [100, 100, 100]);
        $pdf->SetMargins(10, 25, 10);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->AddPage();
        
        // Build HTML table — TCPDF renders HTML natively
        $html = '<table border="1" cellpadding="4" cellspacing="0" style="font-size: 9px;">';
        $html .= '<thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th style="background-color:#4472C4;color:#ffffff;font-weight:bold;">' . htmlspecialchars((string)$h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        
        $toggle = false;
        foreach ($data_rows as $row) {
            $bg     = $toggle ? '#F2F2F2' : '#FFFFFF';
            $toggle = !$toggle;
            $html  .= "<tr style=\"background-color:{$bg}\">";
            foreach ($row as $cell) {
                // Strip HTML badges/tags from cells so PDF renders cleanly
                $html .= '<td>' . htmlspecialchars(strip_tags((string)$cell)) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        
        $pdf->SetFont('helvetica', '', 9);
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Output($filename . '_' . date('Ymd') . '.pdf', 'D');
        exit;
    }
}