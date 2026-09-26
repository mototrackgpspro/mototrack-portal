# DGePay Payment Gateway PHP Demo

A single-file PHP demo for integrating with DGePay Payment Gateway. This demo includes all necessary APIs: Authentication, Initiate Payment, Check Transaction Status, and Callback handling.

## Requirements

- PHP 7.4 or higher
- cURL extension enabled
- OpenSSL extension enabled

## Quick Start

### For Mac

1. **Check PHP installation:**
   ```bash
   php -v
   ```

2. **If PHP is not installed, install via Homebrew:**
   ```bash
   brew install php
   ```

3. **Navigate to the demo directory:**
   ```bash
   cd /path/to/dgepay-pg-php-demo
   ```

4. **Start PHP development server:**
   ```bash
   php -S localhost:8000
   ```

5. **Open in browser:**
   ```
   http://localhost:8000/dgepay_demo.php
   ```

### For Ubuntu/Linux

1. **Install PHP (if not installed):**
   ```bash
   sudo apt update
   sudo apt install php php-cli php-curl php-openssl
   ```

2. **Check PHP installation:**
   ```bash
   php -v
   ```

3. **Navigate to the demo directory:**
   ```bash
   cd /path/to/dgepay-pg-php-demo
   ```

4. **Start PHP development server:**
   ```bash
   php -S localhost:8000
   ```

5. **Open in browser:**
   ```
   http://localhost:8000/dgepay_demo.php
   ```

### For Windows

1. **Install Visual C++ Redistributable (REQUIRED):**
   - Download and install **Visual C++ Redistributable for Visual Studio 2015-2022** (x64):
     - https://aka.ms/vs/17/release/vc_redist.x64.exe
   - This fixes the `VCRUNTIME140.dll` compatibility error

2. **Install PHP:**
   - Download PHP from https://windows.php.net/download/
   - Choose **Thread Safe (TS)** version for x64
   - Extract to a folder (e.g., `C:\php`)
   - Add PHP to your system PATH:
     - Right-click "This PC" → Properties → Advanced System Settings → Environment Variables
     - Edit "Path" → Add `C:\php`

3. **Create php.ini file (if missing):**
   - Go to your PHP folder (e.g., `C:\php`)
   - You'll see `php.ini-development` or `php.ini-production`
   - **Copy** one of these files and **rename** it to `php.ini`
   - This is required for PHP to load extensions

4. **Enable cURL and OpenSSL extensions:**
   - Find your `php.ini` file location:
     ```cmd
     php --ini
     ```
   - Open `php.ini` in Notepad (as Administrator)
   - Find these lines and **remove the semicolon (;)** at the beginning:
     ```ini
     ;extension=curl
     ;extension=openssl
     ```
   - Change to:
     ```ini
     extension=curl
     extension=openssl
     ```
   - Also make sure this line is uncommented:
     ```ini
     extension_dir = "ext"
     ```
   - Save the file
   - **Restart Command Prompt/PowerShell**

5. **Verify extensions are enabled:**
   ```cmd
   php -m | findstr curl
   php -m | findstr openssl
   ```
   Both should show `curl` and `openssl` in the output

6. **Navigate to the demo directory:**
   ```cmd
   cd C:\path\to\dgepay-pg-php-demo
   ```

7. **Start PHP development server:**
   ```cmd
   php -S localhost:8000
   ```

8. **Open in browser:**
   ```
   http://localhost:8000/dgepay_demo.php
   ```

## Using the Demo

1. **Configure Credentials:**
   - Fill in the Configuration form at the top with your:
     - Base URL (UAT or Production)
     - Client ID
     - API Key
     - Secret Key
     - Redirect URL
   - Click "Save Configuration"

2. **Authenticate:**
   - The system will automatically authenticate when you use any API
   - Or click "Authenticate Now" to get a token manually

3. **Initiate Payment:**
   - Fill in the payment form
   - Click "Initiate Payment & Redirect"
   - You'll be redirected to the DGePay payment page

4. **Check Status:**
   - After payment, use the "Check Transaction Status" section
   - The transaction ID is automatically saved from the last payment

5. **View Callback Data:**
   - When redirected back with callback data, it will be automatically decrypted and displayed

## Production Deployment

For production use, deploy the file to your web server (Apache/Nginx) instead of using the PHP development server. Ensure:

- PHP 7.4+ is installed
- cURL and OpenSSL extensions are enabled
- The redirect URL is registered with DGePay
- HTTPS is configured for security

## Troubleshooting

### Windows Specific Issues

- **"VCRUNTIME140.dll is not compatible"**: 
  - Download and install Visual C++ Redistributable: https://aka.ms/vs/17/release/vc_redist.x64.exe
  - Restart your computer after installation
  - Try running PHP again

- **"Configuration file (php.ini) Path: (none)"** or **"configuration files not loaded or none"**:
  - PHP needs a `php.ini` file. Create it:
    1. Go to your PHP installation folder (e.g., `C:\php`)
    2. You'll see `php.ini-development` or `php.ini-production`
    3. Copy one of these files and rename it to `php.ini`
    4. Open `php.ini` in Notepad
    5. Find and uncomment (remove `;`) these lines:
       ```ini
       extension=curl
       extension=openssl
       extension_dir = "ext"
       ```
    6. Save and restart Command Prompt/PowerShell
    7. Verify: `php --ini` (should now show php.ini path)

- **"Call to undefined function curl_init()"** or **"Call to undefined function openssl_encrypt()"**:
  - Enable cURL and OpenSSL extensions in `php.ini`:
    1. Run: `php --ini` to find php.ini location
    2. If it says "(none)", see the fix above to create php.ini
    3. Open `php.ini` in Notepad (as Administrator)
    4. Find `;extension=curl` and `;extension=openssl`
    5. Remove the semicolon (;) to uncomment: `extension=curl` and `extension=openssl`
    6. Make sure `extension_dir = "ext"` is also uncommented
    7. Save and restart Command Prompt/PowerShell
    8. Verify: `php -m | findstr curl` (should show "curl")

### General Issues

- **"SSL certificate problem: unable to get local issuer certificate"**:
  - **Option 1 (Recommended):** Download CA certificate bundle:
    1. Download `cacert.pem` from: https://curl.se/ca/cacert.pem
    2. Save it in your PHP folder (e.g., `C:\php\cacert.pem`) or demo folder
    3. Edit `php.ini` and add/update:
       ```ini
       curl.cainfo = "C:\php\cacert.pem"
       ```
    4. Save and restart Command Prompt/PowerShell
  
  - **Option 2 (Quick fix for testing only):** The demo will automatically disable SSL verification if no CA bundle is found. **This is NOT secure for production!**
  
  - **For Linux/Mac:** Usually works automatically. If not:
    ```bash
    sudo apt-get install ca-certificates  # Ubuntu/Debian
    # Then update php.ini:
    curl.cainfo = "/etc/ssl/certs/ca-certificates.crt"
    ```

- **"cURL not found"**: Install php-curl extension
- **"OpenSSL not found"**: Install php-openssl extension
- **Port already in use**: Change the port (e.g., `php -S localhost:8080`)
- **Decryption fails**: Verify your Secret Key matches the one used during payment initiation

## Support

For integration support, contact DGePay support team.

