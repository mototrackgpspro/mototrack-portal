<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Ownership Certificate - {{ $registration_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 16mm;
        }

        body {
            margin: 0;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: {{ $font_size ?? 10 }}px;
            color: #334155;
            line-height: 1.45;
        }

        .header {
            text-align: center;
            border-bottom: 2px solid #23476b;
            padding-bottom: 12px;
        }

        .logo {
            display: block;
            margin: 0 auto 8px;
            width: 280px;
            max-width: 60%;
            height: auto;
        }

        .company {
            font-size: 1.7em;
            font-weight: bold;
            color: #111827;
        }

        .title {
            text-align: center;
            margin: 18px 0;
        }

        h1 {
            font-size: 1.5em;
            line-height: 1.5;
            margin: 0;
            color: #111827;
        }

        .license {
            color: #2b6cb0;
            margin-top: 5px;
        }

        p {
            margin: 12px 0;
            text-align: justify;
        }

        .box {
            background: #f8fafc;
            border: 1px solid #d9e6f7;
            padding: 10px;
            margin-bottom: 14px;
        }

        h2 {
            font-size: 1em;
            color: #1e293b;
            text-transform: uppercase;
            margin: 0 0 7px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        td {
            vertical-align: top;
            padding: 4px 0;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        .label {
            width: 36%;
            color: #64748b;
            padding-right: 7px;
        }

        .value {
            font-weight: bold;
            color: #0f172a;
        }

        .columns>tbody>tr>td {
            width: 50%;
            padding: 0;
        }

        .columns .left {
            padding-right: 7px;
        }

        .columns .right {
            padding-left: 7px;
        }

        .columns .label {
            width: 43%;
        }

        .status-active,
        .status-connected {
            color: #15803d;
        }

        .text-danger {
            color: #b91c1c;
        }

        .verification {
            text-align: center;
            margin-top: 18px;
            page-break-inside: avoid;
        }

        .qr {
            width: 220px;
            height: 220px;
        }

        .caption {
            margin-top: 4px;
        }

        .footer {
            text-align: center;
            color: #64748b;
            font-style: italic;
            margin-top: 20px;
        }

        a {
            color: #23476b;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="header">
        @if ($company_logo)
            <img class="logo" src="{{ $company_logo }}" alt="Company logo">
        @endif
        <div class="company">{{ $company_name }}</div>
        <div>{{ $company_address }}</div>
        <div>Tel: {{ $company_phone }} | Email: {{ $company_email }}</div>
    </div>
    <div class="title">
        <h1>VEHICLE GPS DEVICE<br>OWNERSHIP CERTIFICATE</h1>
        @if ($btrc_license)
            <div class="license">{{ $btrc_license }}</div>
        @endif
    </div>
    <p>This is to certify that the following GPS tracking device has been officially purchased/owned by the customer and
        is mapped with the vehicle details below.</p>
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
            <td class="left">
                <div class="box">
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
                </div>
            </td>
            <td class="right">
                <div class="box">
                    <h2>Validity Information</h2>
                    <table>
                        <tr>
                            <td class="label">Certificate No.</td>
                            <td class="value">{{ $certificate_no }}</td>
                        </tr>
                        <tr>
                            <td class="label">Date of Issue</td>
                            <td class="value">{{ $issued_at }}</td>
                        </tr>
                        <tr>
                            <td class="label">Valid Until</td>
                            <td class="value">{{ $valid_until }}</td>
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
                            <td class="label">Installation Date</td>
                            <td class="value">{{ $installed_at }}</td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>
    <p>The ownership of the above GPS device is hereby transferred to the above-mentioned customer. Device unlocking and
        platform migration support will be provided upon valid ownership verification.</p>
    <div class="verification">
        <a href="{{ $certificate_url }}"><img class="qr" src="{{ $qr_code }}"
                alt="Scan to verify this certificate"></a>
        <div class="caption"><a href="{{ $certificate_url }}">Scan to Verify</a></div>
    </div>
    <div class="footer">This is a system-generated certificate; no physical signature is required.</div>
</body>

</html>
