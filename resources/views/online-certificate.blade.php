@php $paper = trim(view('certificate-background')->render()); @endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Ownership Certificate - {{ $registration_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            background: #fffdf8;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: {{ $font_size ?? 11 }}px;
            color: #334155;
            line-height: 1.4;
        }

        /* The sheet is sized in percentages (A4 = 1 : 1.412), so it fills the whole page whatever scale the
           PDF engine lays the page out at. Everything on it is positioned inside this box. */
        .page {
            position: relative;
            width: 100%;
            height: 0;
            padding-bottom: 141.2%;
            background-image: url("{!! $paper !!}");
            background-repeat: no-repeat;
            background-size: 100% 100%;
            overflow: visible;
        }

        .content {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            padding: 6.5% 13% 0 13%;
        }

        .header {
            text-align: center;
        }

        .head-row {
            margin-top: 0;
        }

        .head-row td {
            vertical-align: middle;
            padding: 0;
        }

        .head-row .side {
            width: 33%;
        }

        .logo {
            display: block;
            margin: 0;
            width: 180px;
            max-width: 100%;
            height: auto;
        }

        .company {
            font-family: 'DejaVu Serif', Georgia, serif;
            font-size: 1.35em;
            font-weight: bold;
            color: #0d2a4a;
            white-space: nowrap;
        }

        .addr {
            color: #5c6b7a;
            font-size: 0.92em;
        }

        .rule {
            text-align: center;
            color: #b8862e;
            border-top: 1px solid #b8862e;
            height: 0;
            margin: 10px 0 12px;
            line-height: 0;
        }

        .rule span {
            display: inline-block;
            position: relative;
            top: -7px;
            padding: 0 10px;
            background: #fffdf8;
            font-size: 1.1em;
            line-height: 1;
        }

        .title {
            text-align: center;
            margin: 4px 0 10px;
        }

        .title .t1 {
            font-family: 'DejaVu Serif', Georgia, serif;
            font-size: 1.3em;
            font-weight: bold;
            color: #0d2a4a;
            letter-spacing: 2px;
        }

        .title .t2 {
            font-family: 'DejaVu Serif', Georgia, serif;
            font-size: 1.75em;
            font-weight: bold;
            color: #b8862e;
            letter-spacing: 2px;
            margin-top: 3px;
        }

        .license {
            color: #0d2a4a;
            margin-top: 5px;
            font-size: 0.95em;
        }

        p {
            margin: 9px 0;
            text-align: justify;
            color: #475569;
        }

        .box {
            background: rgba(255, 255, 255, 0.55);
            border: 1px solid #d8c9a3;
            padding: 10px 12px;
            margin-bottom: 12px;
        }

        h2 {
            font-size: 0.95em;
            color: #0d2a4a;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            margin: 0 0 6px;
            padding-bottom: 4px;
            border-bottom: 1px solid #d8c9a3;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        td {
            vertical-align: top;
            padding: 3px 0;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .label {
            width: 38%;
            color: #64748b;
            padding-right: 7px;
        }

        .value {
            font-weight: bold;
            color: #0f172a;
        }

        /* the two cells ARE the boxes, so the table always keeps them the same height */
        .columns {
            margin-bottom: 12px;
        }

        .columns>tbody>tr>td.cell {
            width: 49%;
            padding: 10px 12px;
            background: rgba(255, 255, 255, 0.55);
            border: 1px solid #d8c9a3;
        }

        .columns>tbody>tr>td.gap {
            width: 2%;
            padding: 0;
        }

        .columns .label {
            width: 45%;
        }

        .status-active,
        .status-connected {
            color: #15803d;
        }

        .text-danger {
            color: #b91c1c;
        }

        /* installation / issue / expiry */
        .tiles {
            margin: 10px 0 6px;
        }

        .tiles td {
            vertical-align: middle;
            text-align: center;
            padding: 9px 4px;
            background: rgba(255, 255, 255, 0.6);
            border: 1px solid #d8c9a3;
        }

        .tiles .cap {
            font-size: 0.8em;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.9px;
        }

        .tiles .val {
            font-family: 'DejaVu Serif', Georgia, serif;
            font-weight: bold;
            font-size: 1.12em;
            color: #0d2a4a;
            margin-top: 3px;
        }

        .verification {
            text-align: center;
            margin-top: 6px;
            page-break-inside: avoid;
        }

        .qr {
            width: 195px;
            height: 195px;
        }

        .caption {
            margin-top: 2px;
            font-size: 0.9em;
        }

        .footer {
            text-align: center;
            color: #64748b;
            font-style: italic;
            font-size: 0.92em;
            margin-top: 8px;
        }

        a {
            color: #0d2a4a;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="page">
        <div class="content">
            <div class="header">
                <table class="head-row">
                    <tr>
                        <td class="side">
                            @if ($company_logo)
                                <img class="logo" src="{{ $company_logo }}" alt="Company logo">
                            @endif
                        </td>
                        <td>
                            <div class="company">{{ $header_title }}</div>
                        </td>
                        <td class="side"></td>
                    </tr>
                </table>
                <div class="addr" style="margin-top:8px;">{{ $company_address }}</div>
                <div class="addr">Tel: {{ $company_phone }} | Email: {{ $company_email }}</div>
            </div>

            <div class="rule"><span>&#9670;</span></div>

            <div class="title">
                <div class="t1">VEHICLE GPS DEVICE</div>
                <div class="t2">OWNERSHIP CERTIFICATE</div>
                @if ($btrc_license)
                    <div class="license">{{ $btrc_license }}</div>
                @endif
            </div>

            <p>This is to certify that the following GPS tracking device has been officially purchased/owned by the
                customer and is mapped with the vehicle details below.</p>

            <div class="box">
                <h2>Customer / Owner Information</h2>
                <table>
                    <tr>
                        <td class="label">Customer / Organization Name</td>
                        <td class="value">{{ $customer_name }}</td>
                    </tr>
                    <tr>
                        <td class="label">Address</td>
                        <td class="value">{{ $customer_address }}</td>
                    </tr>
                    <tr>
                        <td class="label">Contact Number</td>
                        <td class="value">{{ $customer_phone }}</td>
                    </tr>
                    <tr>
                        <td class="label">Email</td>
                        <td class="value">{{ $customer_email }}</td>
                    </tr>
                </table>
            </div>

            <table class="columns">
                <tr>
                    <td class="cell">
                        <h2>Vehicle Information</h2>
                        <table>
                            <tr>
                                <td class="label">Registration No.</td>
                                <td class="value">{{ $registration_no }}</td>
                            </tr>
                            <tr>
                                <td class="label">Chassis No.</td>
                                <td class="value">{{ $chassis_no }}</td>
                            </tr>
                            <tr>
                                <td class="label">Engine No.</td>
                                <td class="value">{{ $engine_no }}</td>
                            </tr>
                            <tr>
                                <td class="label">Vehicle Type</td>
                                <td class="value">{{ $vehicle_type }}</td>
                            </tr>
                            <tr>
                                <td class="label">Brand / Model</td>
                                <td class="value">{{ $brand_model }}</td>
                            </tr>
                            <tr>
                                <td class="label">SOS Button</td>
                                <td class="value">{{ $sos_button }}</td>
                            </tr>
                        </table>
                    </td>
                    <td class="gap"></td>
                    <td class="cell">
                        <h2>Certificate Information</h2>
                        <table>
                            <tr>
                                <td class="label">Certificate No.</td>
                                <td class="value">{{ $certificate_no }}</td>
                            </tr>
                            <tr>
                                <td class="label">Issued By</td>
                                <td class="value">{{ $company_name }}</td>
                            </tr>
                            <tr>
                                <td class="label">Subscription Status</td>
                                <td class="value {{ $subscription_class }}">{{ $subscription }}</td>
                            </tr>
                            <tr>
                                <td class="label">GPS Connection</td>
                                <td class="value {{ $gps_class }}">{{ $gps_connection }}</td>
                            </tr>
                            <tr>
                                <td class="label">Device Status</td>
                                <td class="value {{ $device_status_class }}">{{ $device_status }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <p>The ownership of the above GPS device is hereby transferred to the above-mentioned customer. Device
                unlocking and platform migration support will be provided upon valid ownership verification.</p>

            <table class="tiles">
                <tr>
                    <td>
                        <div class="cap">Installation</div>
                        <div class="val">{{ $installed_at }}</div>
                    </td>
                    <td>
                        <div class="cap">Date of Issue</div>
                        <div class="val">{{ $issued_at }}</div>
                    </td>
                    <td>
                        <div class="cap">Valid Till</div>
                        <div class="val">{{ $valid_until }}</div>
                    </td>
                </tr>
            </table>

            <div class="verification">
                <a href="{{ $certificate_url }}"><img class="qr" src="{{ $qr_code }}"
                        alt="Scan to verify this certificate"></a>
                <div class="caption"><a href="{{ $certificate_url }}">Scan to Verify</a></div>
            </div>

            <div class="footer">This is a system-generated certificate; no physical signature is required.</div>
        </div>
    </div>
</body>

</html>
