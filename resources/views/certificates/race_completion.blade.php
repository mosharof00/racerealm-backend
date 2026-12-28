<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $title ?? 'Certificate of Completion' }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 0;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            background-color: #0b1120;
            color: #f8fafc;
            width: 297mm;
            height: 210mm;
            position: relative;
            overflow: hidden;
        }
        .cert-container {
            width: 285mm;
            height: 198mm;
            margin: 6mm auto;
            background: #0f172a;
            border: 3px solid #d97706;
            position: relative;
        }
        .corner-accent {
            position: absolute;
            width: 28px;
            height: 28px;
            border: 3px solid #fbbf24;
            z-index: 10;
        }
        .corner-tl { top: 10px; left: 10px; border-right: none; border-bottom: none; }
        .corner-tr { top: 10px; right: 10px; border-left: none; border-bottom: none; }
        .corner-bl { bottom: 10px; left: 10px; border-right: none; border-top: none; }
        .corner-br { bottom: 10px; right: 10px; border-left: none; border-top: none; }
        
        .inner-frame {
            margin: 12px;
            height: 184mm;
            border: 1px dashed rgba(217, 119, 6, 0.4);
            padding: 20px 32px;
            text-align: center;
        }
        .org-badge {
            display: inline-block;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 4px;
            text-transform: uppercase;
            color: #38bdf8;
            margin-bottom: 4px;
        }
        .cert-header {
            font-size: 28px;
            font-weight: 800;
            letter-spacing: 4px;
            text-transform: uppercase;
            color: #f59e0b;
            margin: 0;
            line-height: 1.1;
        }
        .cert-subtitle {
            font-size: 10px;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: #94a3b8;
            margin-top: 4px;
            margin-bottom: 12px;
        }
        .presented-text {
            font-size: 11px;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #cbd5e1;
            margin-bottom: 6px;
        }
        .recipient-name {
            font-size: 32px;
            font-weight: 700;
            color: #ffffff;
            font-family: Georgia, 'Times New Roman', serif;
            letter-spacing: 1px;
            margin: 2px 0 4px;
            padding-bottom: 4px;
            border-bottom: 2px solid rgba(245, 158, 11, 0.5);
            display: inline-block;
            min-width: 300px;
        }
        .completion-desc {
            font-size: 12px;
            color: #94a3b8;
            margin: 6px 0 2px;
        }
        .event-title {
            font-size: 20px;
            font-weight: 700;
            color: #38bdf8;
            margin: 2px 0 12px;
            letter-spacing: 0.5px;
        }
        .stats-table {
            width: 90%;
            margin: 0 auto 12px;
            border-collapse: separate;
            border-spacing: 12px 0;
        }
        .stat-card {
            background: #1e293b;
            border: 1px solid #334155;
            padding: 8px 12px;
            text-align: center;
            border-radius: 6px;
        }
        .stat-label {
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #94a3b8;
            margin-bottom: 4px;
        }
        .stat-value {
            font-size: 15px;
            font-weight: 700;
            color: #fbbf24;
        }
        .footer-table {
            width: 100%;
            margin-top: 10px;
            border-collapse: collapse;
        }
        .footer-table td {
            vertical-align: bottom;
        }
        .meta-text {
            font-size: 10px;
            color: #64748b;
            line-height: 1.4;
        }
        .meta-text strong {
            color: #cbd5e1;
        }
        .seal-wrapper {
            text-align: center;
        }
        .seal-box {
            display: inline-block;
            width: 64px;
            height: 64px;
            border-radius: 50%;
            border: 2px dashed #f59e0b;
            padding: 3px;
            background: #1e293b;
        }
        .seal-inner {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            border: 1px solid #fbbf24;
            background: #0f172a;
            color: #fbbf24;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            line-height: 52px;
            text-align: center;
        }
        .signature-box {
            text-align: right;
            padding-right: 10px;
        }
        .signature-line {
            display: inline-block;
            width: 160px;
            border-bottom: 1px solid #475569;
            margin-bottom: 6px;
        }
        .signature-name {
            font-size: 12px;
            font-weight: 700;
            color: #f8fafc;
            margin: 0;
        }
        .signature-role {
            font-size: 10px;
            color: #94a3b8;
            margin: 2px 0 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
    </style>
</head>
<body>
    <div class="cert-container">
        <div class="corner-accent corner-tl"></div>
        <div class="corner-accent corner-tr"></div>
        <div class="corner-accent corner-bl"></div>
        <div class="corner-accent corner-br"></div>

        <div class="inner-frame">
            <div class="org-badge">{{ $organizationName ?: $appName }}</div>
            <h1 class="cert-header">Certificate of Completion</h1>
            <div class="cert-subtitle">Official Recognition of Athletic Achievement</div>

            <div class="presented-text">This is proudly presented to</div>
            <div class="recipient-name">{{ $recipientName }}</div>

            <div class="completion-desc">for successfully participating in and completing the official race</div>
            <div class="event-title">{{ $eventTitle }}@if($categoryPlace ?? null) <span style="font-size: 0.6em; font-weight: normal;">({{ $categoryPlace }})</span>@endif</div>

            <table class="stats-table">
                <tr>
                    <td class="stat-card" width="25%">
                        <div class="stat-label">Bib Number</div>
                        <div class="stat-value">{{ $bibNumber ?? 'N/A' }}</div>
                    </td>
                    <td class="stat-card" width="25%">
                        <div class="stat-label">Distance</div>
                        <div class="stat-value">{{ $distance ?? 'Official' }}</div>
                    </td>
                    <td class="stat-card" width="25%">
                        <div class="stat-label">Recorded Time</div>
                        <div class="stat-value">{{ $finishTime ?? '--:--:--' }}</div>
                    </td>
                    <td class="stat-card" width="25%">
                        <div class="stat-label">Status / Rank</div>
                        <div class="stat-value">{{ $rank ? '#'.$rank : ($raceStatus === 'finished' ? 'Finished' : ucfirst((string) $raceStatus)) }}</div>
                    </td>
                </tr>
            </table>

            <table class="footer-table">
                <tr>
                    <td width="35%" style="text-align: left;">
                        <div class="meta-text">
                            <div><strong>Issue Date:</strong> {{ $issuedDate }}</div>
                            <div><strong>Certificate ID:</strong> {{ $certificateId }}</div>
                            <div><strong>Verification:</strong> {{ $appName }} Official Record</div>
                        </div>
                    </td>
                    <td width="30%" class="seal-wrapper">
                        <div class="seal-box">
                            <div class="seal-inner">OFFICIAL</div>
                        </div>
                    </td>
                    <td width="35%" class="signature-box">
                        <div class="signature-line"></div>
                        <div class="signature-name">{{ $organizerName }}</div>
                        <div class="signature-role">{{ $organizationName ?: 'Race Director' }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
