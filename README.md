# RHU System Installation/Setup Guide

This guide will walk you through the process of setting up and running the RHU (Rural Health Unit) System on your local machine.

## 1. Prerequisites

Before you begin, ensure you have the following installed on your system:

*   **XAMPP**: Required for Apache webserver, MySQL database, and PHP. You can download it from [apachefriends.org](https://www.apachefriends.org/index.html).
*   **PHP**: Version 7.4 or higher (usually included with XAMPP).
*   **Composer**: A dependency manager for PHP. You can download it from [getcomposer.org](https://getcomposer.org/download/).

## 2. XAMPP Setup

1.  Open your **XAMPP Control Panel**.
2.  **Start** the **Apache** and **MySQL** services.
3.  Verify that both services are running (they should have a green status indicator).

## 3. Project Setup

1.  **Download/Clone**: If you have a zip file of the source code, extract it. If you cloned it via Git, ensure you have the latest version.
2.  **Copy Project Folder**: Copy the entire project folder (e.g., `rhu`) into your XAMPP's web server directory. This is typically `C:\\xampp\\htdocs\\`.
    *   The final path to your project should be similar to: `C:\\xampp\\htdocs\\rhu`

## 4. Database Setup

1.  **Access phpMyAdmin**: Open your web browser and navigate to `http://localhost/phpmyadmin`.
2.  **Create Database**:
    *   Click on "New" in the left sidebar.
    *   Enter `rhu_db` as the database name.
    *   Select a collation (e.g., `utf8mb4_general_ci`) and click "Create".
3.  **Import SQL Files**:
    *   Select the `rhu_db` database from the left sidebar in phpMyAdmin.
    *   Click on the "Import" tab.
    *   **Import `sql/medical_records.sql`**:
        *   Click "Choose File" and locate `medical_records.sql` inside the `sql` folder of your project.
        *   Click "Go" at the bottom of the page.
    *   **Import `sql/queuing_system_export.sql`**:
        *   After the first import is successful, click on the "Import" tab again (while `rhu_db` is still selected).
        *   Click "Choose File" and locate `queuing_system_export.sql` inside the `sql` folder.
        *   Click "Go".

## 5. Dependencies Installation

1.  **Open Terminal/Command Prompt**:
2.  **Navigate to Project Directory**: Change your current directory to the project folder within `htdocs`.
    ```bash
    cd C:\\xampp\\htdocs\\rhu
    ```
3.  **Install Dependencies**: Run the following command to install the PHP dependencies defined in `composer.json`:
    ```bash
    composer install
    ```
    This will create a `vendor` directory in your project.

## 6. Configuration

1.  **Database Configuration**:
    *   Navigate to the `config` directory within your project.
    *   Open `config.php` in a text editor.
    *   Verify and update the database connection settings if they differ from the defaults:
        *   `DB_SERVER` (e.g., 'localhost')
        *   `DB_USERNAME` (e.g., 'root')
        *   `DB_PASSWORD` (e.g., '')
        *   `DB_NAME` (e.g., 'rhu_db')
2.  **Email Configuration** (Optional):
    *   If your application uses email features, navigate to the `config` directory.
    *   Open `email_config.php` in a text editor.
    *   Update the email settings (SMTP server, port, username, password, etc.) as required.

## 7. Accessing the Application

Once the setup is complete, you can access the application through your web browser:

*   **Main Application / Patient Side**: `http://localhost/rhu/`
*   **Login Page**: `http://localhost/rhu/login.php`
*   **Admin/Dashboard Side**: `http://localhost/rhu/dashboard/` (or the specific path to your admin area)

## 8. Testing the Installation

Your application may include specific scripts to test parts of the installation:

*   **Database Connection Test**: `http://localhost/rhu/check_db.php`
*   **System Environment Test**: `http://localhost/rhu/test_environment.php`
*   **Email Configuration Test**: `http://localhost/rhu/test_email.php`

## 9. Additional Notes

*   **Frontend Framework**: The system utilizes Bootstrap 5.3.3 for its user interface.
*   **File Uploads**: Ensure that the `uploads/` directory within your project has the necessary write permissions for the web server.
*   **Core Features**:
    *   Patient Registration
    *   Appointment Booking
    *   Queue Management
    *   Medical Records Management
    *   User Authentication

## 10. Troubleshooting

*   **Database Connection Issues**:
    *   Double-check the credentials in `config/config.php`.
    *   Ensure the MySQL service is running in XAMPP.
    *   Verify the database `rhu_db` exists and the SQL files were imported correctly.
*   **File Upload Issues**:
    *   Confirm write permissions for the `uploads/` directory.
    *   Check PHP's `upload_max_filesize` and `post_max_size` directives in `php.ini` if you encounter issues with large files.
*   **Email Not Working**:
    *   Verify all settings in `config/email_config.php`.
    *   Check if your XAMPP is configured to send emails (e.g., via Mercury Mail or by configuring `php.ini` and `sendmail.ini`).
*   **Composer Issues**:
    *   Ensure Composer is installed correctly and added to your system's PATH.
*   **Pages Not Loading / 404 Errors**:
    *   Verify Apache is running.
    *   Check that the project folder name (`rhu`) matches the URL path.
    *   Look for errors in Apache's error log (`C:\\xampp\\apache\\logs\\error.log`).
    *   Ensure `.htaccess` files (if any) are configured correctly and `mod_rewrite` is enabled in Apache.

---

This should provide a comprehensive guide for users to set up your RHU system.