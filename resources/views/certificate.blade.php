@php $paper = trim(view('certificate-background')->render()); @endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Ownership Certificate - iTracker</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700;900&family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --navy: #0d2a4a;
            --navy-deep: #081b30;
            --gold: #b8862e;
            --gold-light: #e9c26b;
            --paper: #fdfcf9;
            --ink: #1c2b3a;
            --muted: #5c6b7a;
            --line: #d8c9a3;
        }

        html,
        body {
            height: 100%;
        }

        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: linear-gradient(180deg, #e7ecf2 0%, #dfe6ee 100%);
            color: var(--ink);
            padding-top: env(safe-area-inset-top, 0px);
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }

        .action-bar {
            max-width: 210mm;
            margin: 0 auto 18px auto;
            padding: 0 8px;
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .action-bar .btn {
            font-weight: 600;
            letter-spacing: .2px;
            border-radius: 6px;
            padding: .6rem 1.25rem;
        }

        .btn-track {
            background: var(--navy);
            border-color: var(--navy);
            color: #fff;
        }

        .btn-track:hover {
            background: var(--navy-deep);
            color: #fff;
        }

        .certificate-paper {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background-color: var(--paper);
            background-image: url("{!! $paper !!}");
            background-repeat: no-repeat;
            background-size: 100% 100%;
            box-shadow: 0 8px 30px rgba(8, 27, 48, .18);
            position: relative;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .cert-inner {
            position: relative;
            z-index: 1;
            padding: 18mm 24mm 17mm 24mm;
            display: flex;
            flex-direction: column;
            min-height: 297mm;
            box-sizing: border-box;
        }

        .letterhead {
            text-align: center;
            border-bottom: 2px solid var(--navy);
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .letterhead .company {
            font-family: 'Merriweather', serif;
            font-weight: 900;
            font-size: 19px;
            color: var(--navy);
            letter-spacing: .3px;
        }

        .letterhead .addr {
            font-size: 10.5px;
            color: var(--muted);
            margin-top: 2px;
        }

        .lh-row {
            display: flex;
            align-items: center;
            margin-top: 8px;
        }

        .lh-row .side {
            flex: 0 0 30%;
            text-align: left;
        }

        .lh-row .side img {
            width: 150px;
            max-width: 100%;
            height: auto;
        }

        .lh-row .info {
            flex: 1;
        }

        .badges-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 16px 0 6px 0;
        }

        .badges-row img {
            height: 52px;
            object-fit: contain;
        }

        .title-block {
            text-align: center;
        }

        .title-block .t1 {
            font-family: 'Merriweather', serif;
            font-weight: 900;
            font-size: 15px;
            color: var(--navy);
            letter-spacing: 1px;
        }

        .title-block .t2 {
            font-family: 'Merriweather', serif;
            font-weight: 900;
            font-size: 15px;
            color: var(--gold);
            letter-spacing: 1px;
        }

        .title-block .lic {
            font-size: 10.5px;
            color: var(--navy);
            font-weight: 600;
            margin-top: 4px;
        }

        .intro-text {
            font-size: 12px;
            color: var(--muted);
            text-align: justify;
            line-height: 1.6;
            margin: 16px 0;
        }

        .info-card {
            background: rgba(255, 255, 255, .72);
            border: 1px solid var(--line);
            border-radius: 6px;
            padding: 14px 16px;
            margin-bottom: 14px;
        }

        .info-card .card-title {
            font-size: 11px;
            font-weight: 700;
            color: var(--navy);
            border-bottom: 1px solid var(--line);
            padding-bottom: 6px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .info-card .card-title i {
            color: var(--gold);
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
            font-size: 11.5px;
            border-bottom: 1px dashed #e2e8f0;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-row .label {
            color: var(--muted);
        }

        .info-row .value {
            font-weight: 700;
            color: var(--ink);
            text-align: right;
        }

        .status-active {
            color: #1a7d3a;
        }

        /* installation / issue / expiry */
        .tiles {
            display: flex;
            gap: 10px;
            margin: 20px 0 6px 0;
            text-align: center;
        }

        .tiles > div {
            flex: 1;
            padding: 10px 6px;
            background: rgba(255, 255, 255, .65);
            border: 1px solid var(--line);
            border-radius: 4px;
        }

        .tiles .cap {
            font-size: 9.5px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .9px;
        }

        .tiles .val {
            font-family: 'Merriweather', serif;
            font-weight: 700;
            font-size: 13.5px;
            color: var(--navy);
            margin-top: 4px;
        }


        .status-connected {
            color: #1a7d3a;
        }

        .cols {
            display: flex;
            gap: 14px;
        }

        .cols .info-card {
            flex: 1;
            margin-bottom: 0;
        }

        .transfer-text {
            font-size: 12px;
            color: var(--muted);
            line-height: 1.6;
            text-align: justify;
            margin: 18px 0 6px 0;
        }

        .footer-note {
            margin-top: auto;
            padding-top: 26px;
            text-align: center;
            font-size: 10.5px;
            color: var(--muted);
            font-style: italic;
            border-top: 1px solid var(--line);
        }

        @media (prefers-color-scheme: dark) {
            body:not([data-theme="light"]) {
                background: #12161c;
            }
        }

        @media screen and (max-width:850px) {
            .certificate-paper {
                zoom: min(1, calc((100vw - 20px) / 793px));
            }

            .action-bar .btn {
                font-size: 11px;
                padding: .55rem .8rem;
            }
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 0;
            }

            html,
            body {
                width: 210mm;
                height: 297mm;
                overflow: hidden;
                background: #fff;
                padding: 0;
                margin: 0;
            }

            .action-bar {
                display: none;
            }

            .certificate-paper {
                width: 210mm;
                height: 297mm;
                min-height: 297mm;
                max-height: 297mm;
                box-shadow: none;
                border: none;
                margin: 0;
                overflow: hidden;
            }

            .cert-inner {
                height: 297mm;
                min-height: 297mm;
                max-height: 297mm;
                padding: 18mm 22mm 15mm 22mm;
                overflow: hidden;
            }
        }
    </style>
</head>

<body>

    <div class="action-bar">
        <a href="{{ $live_track_url }}" class="btn btn-track" target="_blank">
            <i class="fa-solid fa-location-crosshairs me-2"></i>Live Track
        </a>
        <button class="btn btn-outline-secondary" onclick="window.print()">
            <i class="fa-solid fa-print me-2"></i>Print / Save PDF
        </button>
    </div>

    <div class="certificate-paper">
        <div class="cert-inner">

            <div>
                <div class="letterhead">
                    <div class="lh-row">
                        <div class="side">
                            @if ($company_logo)
                                <img src="{{ $company_logo }}" alt="Logo">
                            @endif
                        </div>
                        <div class="info"><div class="company">{{ $header_title }}</div></div>
                        <div class="side"></div>
                    </div>
                    <div class="addr" style="margin-top:8px;">{{ $company_address }}</div>
                    <div class="addr">Tel: {{ $company_phone }} &nbsp;|&nbsp; Email: {{ $company_email }}</div>
                </div>

                <div class="badges-row">
                    <img src="{{ $btrc_logo }}" alt="BTRC Logo">
                    <div class="title-block">
                        <div class="t1">VEHICLE GPS DEVICE</div>
                        <div class="t2">OWNERSHIP CERTIFICATE</div>
                        <div class="lic">{{ $btrc_license }}</div>
                    </div>
                    <img src="{{ $brta_logo }}" alt="BRTA Logo">
                </div>

                <p class="intro-text">
                    This is to certify that the following GPS tracking device has been officially purchased/owned
                    by the customer and is legally mapped with the vehicle details below.
                </p>

                <div class="info-card">
                    <div class="card-title"><i class="fa-solid fa-user"></i>Customer / Owner Information</div>
                    <div class="info-row"><span class="label">Customer / Organization Name</span><span
                            class="value">{{ $customer_name }}</span></div>
                    <div class="info-row"><span class="label">Address</span><span
                            class="value">{{ $customer_address }}</span></div>
                    <div class="info-row"><span class="label">Contact Number</span><span
                            class="value">{{ $customer_phone }}</span></div>
                    <div class="info-row"><span class="label">Email</span><span
                            class="value">{{ $customer_email }}</span></div>
                </div>

                <div class="cols">
                    <div class="info-card">
                        <div class="card-title"><i class="fa-solid fa-truck"></i>Vehicle Information</div>
                        <div class="info-row"><span class="label">Registration No.</span><span
                                class="value">{{ $registration_no }}</span></div>
                        <div class="info-row"><span class="label">Chassis No.</span><span
                                class="value">{{ $chassis_no }}</span></div>
                        <div class="info-row"><span class="label">Engine No.</span><span
                                class="value">{{ $engine_no }}</span></div>
                        <div class="info-row"><span class="label">Vehicle Type</span><span
                                class="value">{{ $vehicle_type }}</span></div>
                        <div class="info-row"><span class="label">Brand / Model</span><span
                                class="value">{{ $brand_model }}</span></div>
                        <div class="info-row"><span class="label">SOS Button</span><span
                                class="value">{{ $sos_button }}</span></div>
                    </div>
                    <div class="info-card">
                        <div class="card-title"><i class="fa-solid fa-satellite-dish"></i>Certificate Information</div>
                        <div class="info-row"><span class="label">Certificate No.</span><span
                                class="value">{{ $certificate_no }}</span></div>
                        <div class="info-row"><span class="label">Issued By</span><span
                                class="value">{{ $company_name }}</span></div>
                        <div class="info-row"><span class="label">Subscription Status</span><span
                                class="value {{ $subscription_class }}">{{ $subscription }}</span></div>
                        <div class="info-row"><span class="label">GPS Connection</span><span
                                class="value {{ $gps_class }}">{{ $gps_connection }}</span></div>
                        <div class="info-row"><span class="label">Device Status</span><span
                                class="value {{ $device_status_class }}">{{ $device_status }}</span></div>
                    </div>
                </div>

                <p class="transfer-text">
                    The ownership of the above GPS device is hereby transferred to the above-mentioned customer.
                    Device unlocking and platform migration support will be provided upon valid ownership verification.
                </p>
            </div>

            <div class="tiles">
                <div><div class="cap">Installation</div><div class="val">{{ $installed_at }}</div></div>
                <div><div class="cap">Date of Issue</div><div class="val">{{ $issued_at }}</div></div>
                <div><div class="cap">Valid Till</div><div class="val">{{ $valid_until }}</div></div>
            </div>

            <div class="footer-note">
                This is a system-generated certificate; no physical signature is required.
            </div>

        </div>
    </div>

</body>

</html>
