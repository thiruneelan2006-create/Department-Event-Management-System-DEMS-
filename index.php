<?php
/*
╔══════════════════════════════════════════════════════════════════════════════╗
║                    🎓 COLLEGE EVENT MANAGEMENT SYSTEM 🎓                      ║
║                    with Certificates, Excel Reports & More                   ║
║                             by Thiru Project                                 ║
╚══════════════════════════════════════════════════════════════════════════════╝
*/

session_start();
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'thiru';

// 📁 Database Connection
try {
    $conn = new mysqli($host, $user, $pass);
    if ($conn->connect_error) die("❌ Connection failed: " . $conn->connect_error);
    
    $conn->query("CREATE DATABASE IF NOT EXISTS $dbname");
    $conn->select_db($dbname);
    
    // 📦 Create Tables with Certificates
    $tables = [
        "CREATE TABLE IF NOT EXISTS admin (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            full_name VARCHAR(100),
            email VARCHAR(100),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reg_no VARCHAR(20) UNIQUE NOT NULL,
            name VARCHAR(100) NOT NULL,
            department VARCHAR(50) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            phone VARCHAR(15),
            photo VARCHAR(255),
            password VARCHAR(255) NOT NULL,
            status ENUM('pending','active','blocked') DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            description TEXT,
            event_date DATE NOT NULL,
            venue VARCHAR(100),
            max_participants INT DEFAULT 100,
            created_by INT,
            status ENUM('upcoming','ongoing','completed') DEFAULT 'upcoming',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES admin(id)
        )",
        
        "CREATE TABLE IF NOT EXISTS registrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            student_id INT NOT NULL,
            registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            status ENUM('pending','approved','rejected') DEFAULT 'approved',
            attendance_status ENUM('present','absent','late','not_marked') DEFAULT 'not_marked',
            certificate_issued BOOLEAN DEFAULT FALSE,
            certificate_no VARCHAR(50) UNIQUE,
            certificate_issued_date DATE,
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            UNIQUE KEY unique_registration (event_id, student_id)
        )",
        
        "CREATE TABLE IF NOT EXISTS attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            student_id INT NOT NULL,
            marked_date DATE NOT NULL,
            marked_time TIME DEFAULT CURRENT_TIMESTAMP,
            status ENUM('present','absent','late') DEFAULT 'present',
            remarks VARCHAR(255),
            marked_by INT,
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (marked_by) REFERENCES admin(id),
            UNIQUE KEY unique_attendance (event_id, student_id, marked_date)
        )",
        
        "CREATE TABLE IF NOT EXISTS certificates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            registration_id INT NOT NULL,
            event_id INT NOT NULL,
            student_id INT NOT NULL,
            certificate_no VARCHAR(50) UNIQUE NOT NULL,
            issue_date DATE NOT NULL,
            file_path VARCHAR(255),
            verification_code VARCHAR(100) UNIQUE,
            issued_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (registration_id) REFERENCES registrations(id) ON DELETE CASCADE,
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (issued_by) REFERENCES admin(id)
        )"
    ];
    
    foreach ($tables as $sql) $conn->query($sql);
    
    // 👑 Default Admin
    $checkAdmin = $conn->query("SELECT * FROM admin WHERE username = 'admin'");
    if ($checkAdmin->num_rows == 0) {
        $defaultPass = password_hash('admin123', PASSWORD_DEFAULT);
        $conn->query("INSERT INTO admin (username, password, full_name, email) 
                      VALUES ('admin', '$defaultPass', 'Administrator', 'admin@college.edu')");
    }
    
} catch (Exception $e) {
    die("❌ Database Error: " . $e->getMessage());
}

// 🎯 Main Router
$page = $_GET['page'] ?? 'home';
$action = $_GET['action'] ?? '';

// 🚪 Logout
if ($action == 'logout') {
    session_destroy();
    header('Location: index.php');
    exit;
}

// 🔐 Login Handler
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login'])) {
    $username = $conn->real_escape_string($_POST['username']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    
    if ($role == 'admin') {
        $result = $conn->query("SELECT * FROM admin WHERE username = '$username'");
        if ($result->num_rows > 0) {
            $admin = $result->fetch_assoc();
            if (password_verify($password, $admin['password'])) {
                $_SESSION['user_id'] = $admin['id'];
                $_SESSION['username'] = $admin['full_name'] ?? $admin['username'];
                $_SESSION['role'] = 'admin';
                header('Location: index.php?page=dashboard');
                exit;
            }
        }
        $error = "❌ Invalid admin credentials!";
    } else {
        $result = $conn->query("SELECT * FROM students WHERE (reg_no = '$username' OR email = '$username') AND status = 'active'");
        if ($result->num_rows > 0) {
            $student = $result->fetch_assoc();
            if (password_verify($password, $student['password'])) {
                $_SESSION['user_id'] = $student['id'];
                $_SESSION['username'] = $student['name'];
                $_SESSION['role'] = 'student';
                $_SESSION['reg_no'] = $student['reg_no'];
                header('Location: index.php?page=student_dashboard');
                exit;
            }
        }
        $error = "❌ Invalid credentials or account not approved!";
    }
}

// 📝 Student Registration Handler
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_student'])) {
    $reg = $conn->real_escape_string($_POST['reg_no']);
    $name = $conn->real_escape_string($_POST['name']);
    $dept = $conn->real_escape_string($_POST['department']);
    $email = $conn->real_escape_string($_POST['email']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    
    $check = $conn->query("SELECT * FROM students WHERE reg_no = '$reg' OR email = '$email'");
    if ($check->num_rows > 0) {
        $error = "❌ Register number or Email already exists!";
    } else {
        $photo = '';
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
            $target_dir = "uploads/";
            if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
            $photo = $target_dir . time() . '_' . basename($_FILES['photo']['name']);
            move_uploaded_file($_FILES['photo']['tmp_name'], $photo);
        }
        
        $conn->query("INSERT INTO students (reg_no, name, department, email, phone, photo, password, status) 
                      VALUES ('$reg', '$name', '$dept', '$email', '$phone', '$photo', '$password', 'pending')");
        $success = "✅ Registration successful! Your account is pending admin approval.";
    }
}

// 👨‍🎓 Admin Add Student
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_student'])) {
    $reg = $conn->real_escape_string($_POST['reg_no']);
    $name = $conn->real_escape_string($_POST['name']);
    $dept = $conn->real_escape_string($_POST['department']);
    $email = $conn->real_escape_string($_POST['email']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $password = password_hash($_POST['password'] ?? 'student123', PASSWORD_DEFAULT);
    
    $photo = '';
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        $target_dir = "uploads/";
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
        $photo = $target_dir . time() . '_' . basename($_FILES['photo']['name']);
        move_uploaded_file($_FILES['photo']['tmp_name'], $photo);
    }
    
    $conn->query("INSERT INTO students (reg_no, name, department, email, phone, photo, password, status) 
                  VALUES ('$reg', '$name', '$dept', '$email', '$phone', '$photo', '$password', 'active')");
    $success = "✅ Student added successfully!";
}

// ✅ Approve Student
if (isset($_GET['approve_student'])) {
    $id = intval($_GET['approve_student']);
    $conn->query("UPDATE students SET status = 'active' WHERE id = $id");
    header('Location: index.php?page=pending_students');
    exit;
}

// ❌ Reject Student
if (isset($_GET['reject_student'])) {
    $id = intval($_GET['reject_student']);
    $conn->query("DELETE FROM students WHERE id = $id AND status = 'pending'");
    header('Location: index.php?page=pending_students');
    exit;
}

// 📝 Event Handlers
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_event'])) {
    $title = $conn->real_escape_string($_POST['title']);
    $desc = $conn->real_escape_string($_POST['description']);
    $date = $conn->real_escape_string($_POST['event_date']);
    $venue = $conn->real_escape_string($_POST['venue']);
    $max = intval($_POST['max_participants']);
    
    $conn->query("INSERT INTO events (title, description, event_date, venue, max_participants, created_by) 
                  VALUES ('$title', '$desc', '$date', '$venue', $max, {$_SESSION['user_id']})");
    $success = "✅ Event created successfully!";
}

if (isset($_GET['delete_event'])) {
    $id = intval($_GET['delete_event']);
    $conn->query("DELETE FROM events WHERE id = $id");
    header('Location: index.php?page=events');
    exit;
}

// 📋 Event Registration
if (isset($_GET['register_event'])) {
    $event_id = intval($_GET['register_event']);
    $student_id = $_SESSION['user_id'];
    
    $check = $conn->query("SELECT * FROM registrations WHERE event_id = $event_id AND student_id = $student_id");
    if ($check->num_rows == 0) {
        $conn->query("INSERT INTO registrations (event_id, student_id, status) VALUES ($event_id, $student_id, 'approved')");
        $success = "✅ Successfully registered for event!";
    } else {
        $error = "❌ Already registered!";
    }
}

// 📊 Attendance Handler
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['mark_attendance'])) {
    $event_id = intval($_POST['event_id']);
    $date = date('Y-m-d');
    
    foreach ($_POST['attendance'] as $student_id => $status) {
        $student_id = intval($student_id);
        $status = $conn->real_escape_string($status);
        
        $conn->query("INSERT INTO attendance (event_id, student_id, marked_date, status, marked_by) 
                      VALUES ($event_id, $student_id, '$date', '$status', {$_SESSION['user_id']})
                      ON DUPLICATE KEY UPDATE status = '$status'");
        
        // Update registration attendance status
        $conn->query("UPDATE registrations SET attendance_status = '$status' 
                      WHERE event_id = $event_id AND student_id = $student_id");
    }
    $success = "✅ Attendance marked successfully!";
}

// 📤 Excel Upload for Attendance
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['attendance_excel'])) {
    $file = $_FILES['attendance_excel']['tmp_name'];
    $event_id = intval($_POST['event_id']);
    $date = date('Y-m-d');
    
    if (($handle = fopen($file, "r")) !== FALSE) {
        $header = fgetcsv($handle);
        $success_count = 0;
        $error_count = 0;
        
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $reg_no = $conn->real_escape_string($data[0]);
            $status = isset($data[4]) ? $conn->real_escape_string($data[4]) : 'present';
            
            $student = $conn->query("SELECT id FROM students WHERE reg_no = '$reg_no'")->fetch_assoc();
            if ($student) {
                $student_id = $student['id'];
                
                $conn->query("INSERT INTO attendance (event_id, student_id, marked_date, status, marked_by) 
                              VALUES ($event_id, $student_id, '$date', '$status', {$_SESSION['user_id']})
                              ON DUPLICATE KEY UPDATE status = '$status'");
                
                $conn->query("UPDATE registrations SET attendance_status = '$status' 
                              WHERE event_id = $event_id AND student_id = $student_id");
                
                $success_count++;
            } else {
                $error_count++;
            }
        }
        fclose($handle);
        $success = "✅ Attendance imported: $success_count records added, $error_count errors!";
    }
}

// 🎫 Generate Single Certificate
if (isset($_GET['generate_certificate'])) {
    $registration_id = intval($_GET['generate_certificate']);
    
    $reg = $conn->query("SELECT r.*, e.title as event_title, e.event_date, 
                         s.name as student_name, s.reg_no, s.department,
                         a.full_name as admin_name
                         FROM registrations r
                         JOIN events e ON r.event_id = e.id
                         JOIN students s ON r.student_id = s.id
                         LEFT JOIN admin a ON a.id = {$_SESSION['user_id']}
                         WHERE r.id = $registration_id")->fetch_assoc();
    
    if ($reg) {
        $certificate_no = 'CERT-' . date('Y') . '-' . str_pad($registration_id, 6, '0', STR_PAD_LEFT);
        $verification_code = md5($certificate_no . time());
        
        $conn->query("UPDATE registrations SET 
                      certificate_issued = TRUE,
                      certificate_no = '$certificate_no',
                      certificate_issued_date = CURDATE()
                      WHERE id = $registration_id");
        
        $conn->query("INSERT INTO certificates (registration_id, event_id, student_id, 
                      certificate_no, issue_date, verification_code, issued_by)
                      VALUES ($registration_id, {$reg['event_id']}, {$reg['student_id']},
                      '$certificate_no', CURDATE(), '$verification_code', {$_SESSION['user_id']})");
        
        $success = "✅ Certificate generated successfully! Certificate No: $certificate_no";
    }
}

// 🎫 MULTIPLE CERTIFICATE GENERATION - NEW FEATURE
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['generate_multiple_certificates'])) {
    $event_id = intval($_POST['event_id']);
    $selected_students = $_POST['selected_students'] ?? [];
    $certificate_type = $_POST['certificate_type'] ?? 'participation';
    
    if (empty($selected_students)) {
        $error = "❌ Please select at least one student!";
    } else {
        $success_count = 0;
        $error_count = 0;
        $existing_count = 0;
        $absent_count = 0;
        
        foreach ($selected_students as $registration_id) {
            $registration_id = intval($registration_id);
            
            // Get registration details
            $reg = $conn->query("SELECT r.*, e.title as event_title, e.event_date, 
                                 s.name as student_name, s.reg_no, s.department,
                                 a.full_name as admin_name
                                 FROM registrations r
                                 JOIN events e ON r.event_id = e.id
                                 JOIN students s ON r.student_id = s.id
                                 LEFT JOIN admin a ON a.id = {$_SESSION['user_id']}
                                 WHERE r.id = $registration_id")->fetch_assoc();
            
            if ($reg) {
                // Check if certificate already exists
                $check_cert = $conn->query("SELECT id FROM certificates WHERE registration_id = $registration_id");
                
                if ($check_cert->num_rows == 0) {
                    // Check attendance status (optional - you can modify this condition)
                    if ($reg['attendance_status'] == 'present' || $reg['attendance_status'] == 'late') {
                        $certificate_no = 'CERT-' . date('Y') . '-' . str_pad($registration_id, 6, '0', STR_PAD_LEFT);
                        $verification_code = md5($certificate_no . time() . uniqid());
                        
                        // Update registration
                        $conn->query("UPDATE registrations SET 
                                      certificate_issued = TRUE,
                                      certificate_no = '$certificate_no',
                                      certificate_issued_date = CURDATE()
                                      WHERE id = $registration_id");
                        
                        // Insert certificate
                        $conn->query("INSERT INTO certificates (registration_id, event_id, student_id, 
                                      certificate_no, issue_date, verification_code, issued_by)
                                      VALUES ($registration_id, {$reg['event_id']}, {$reg['student_id']},
                                      '$certificate_no', CURDATE(), '$verification_code', {$_SESSION['user_id']})");
                        
                        $success_count++;
                    } else {
                        $absent_count++; // Student not present or late
                    }
                } else {
                    $existing_count++;
                }
            }
        }
        
        if ($success_count > 0) {
            $success = "✅ Successfully generated $success_count certificates!" . 
                      ($existing_count > 0 ? " ($existing_count already existed)" : "") .
                      ($absent_count > 0 ? " ($absent_count skipped - attendance not marked as present)" : "");
        } else {
            $error = "❌ No certificates were generated. " . 
                     ($existing_count > 0 ? "$existing_count already exist. " : "") .
                     ($absent_count > 0 ? "$absent_count students not present." : "Please select students with valid attendance.");
        }
    }
}

// 📦 Bulk Certificate Download (ZIP) - UPDATED WITH COLLEGE & DEPT NAME
if (isset($_GET['bulk_download_certificates'])) {
    $event_id = intval($_GET['event_id']);
    
    // Get event details
    $event = $conn->query("SELECT title FROM events WHERE id = $event_id")->fetch_assoc();
    $event_title = preg_replace('/[^a-zA-Z0-9]/', '_', $event['title']);
    
    // Create temporary directory for certificates
    $temp_dir = 'temp_certs_' . time() . '_' . $event_id;
    if (!file_exists($temp_dir)) {
        mkdir($temp_dir, 0777, true);
    }
    
    // Get all certificates for this event
    $certs = $conn->query("SELECT c.*, s.name as student_name, s.reg_no, s.department, 
                                  e.title as event_title, e.event_date
                           FROM certificates c
                           JOIN students s ON c.student_id = s.id
                           JOIN events e ON c.event_id = e.id
                           WHERE c.event_id = $event_id
                           ORDER BY s.name");
    
    if ($certs->num_rows > 0) {
        // Generate HTML certificates with college name and department
        while ($cert = $certs->fetch_assoc()) {
            $filename = $temp_dir . '/' . preg_replace('/[^a-zA-Z0-9]/', '_', $cert['student_name']) . '_' . $cert['certificate_no'] . '.html';
            
            $html = '<!DOCTYPE html>
            <html>
            <head>
                <title>Certificate of Participation</title>
                <style>
                    body {
                        font-family: "Times New Roman", serif;
                        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                        display: flex;
                        justify-content: center;
                        align-items: center;
                        min-height: 100vh;
                        margin: 0;
                        padding: 20px;
                    }
                    .certificate {
                        width: 1000px;
                        height: 700px;
                        background: white;
                        border: 20px solid #764ba2;
                        padding: 40px;
                        position: relative;
                        box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                        border-radius: 20px;
                        margin: 0 auto;
                    }
                    .certificate::before {
                        content: "🎓";
                        font-size: 80px;
                        position: absolute;
                        top: 20px;
                        left: 20px;
                        opacity: 0.1;
                    }
                    .certificate::after {
                        content: "🎓";
                        font-size: 80px;
                        position: absolute;
                        bottom: 20px;
                        right: 20px;
                        opacity: 0.1;
                    }
                    .college-name {
                        text-align: center;
                        font-size: 28px;
                        color: #764ba2;
                        font-weight: bold;
                        margin-bottom: 5px;
                        text-transform: uppercase;
                    }
                    .college-location {
                        text-align: center;
                        font-size: 16px;
                        color: #667eea;
                        margin-bottom: 5px;
                    }
                    .department-header {
                        text-align: center;
                        font-size: 22px;
                        color: #764ba2;
                        font-weight: bold;
                        margin-bottom: 15px;
                        padding-bottom: 10px;
                        border-bottom: 2px solid #667eea;
                        text-transform: uppercase;
                        letter-spacing: 2px;
                    }
                    h1 {
                        color: #764ba2;
                        font-size: 48px;
                        text-align: center;
                        margin-bottom: 20px;
                        text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
                    }
                    .subtitle {
                        text-align: center;
                        font-size: 24px;
                        color: #667eea;
                        border-bottom: 2px solid #764ba2;
                        padding-bottom: 20px;
                    }
                    .content {
                        text-align: center;
                        font-size: 20px;
                        margin: 40px 0;
                        line-height: 2;
                    }
                    .student-name {
                        font-size: 36px;
                        color: #764ba2;
                        font-weight: bold;
                        margin: 20px 0;
                        text-transform: uppercase;
                    }
                    .event-name {
                        font-size: 28px;
                        color: #764ba2;
                        font-weight: bold;
                    }
                    .footer {
                        display: flex;
                        justify-content: space-between;
                        margin-top: 60px;
                        padding-top: 20px;
                        border-top: 2px solid #764ba2;
                    }
                    .signature {
                        text-align: center;
                    }
                    .verification {
                        position: absolute;
                        bottom: 30px;
                        right: 40px;
                        font-size: 12px;
                        color: gray;
                    }
                    .seal {
                        font-size: 60px;
                        position: absolute;
                        right: 80px;
                        bottom: 100px;
                        opacity: 0.2;
                    }
                    .dept-badge {
                        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                        color: white;
                        padding: 5px 20px;
                        border-radius: 50px;
                        display: inline-block;
                        margin: 10px 0;
                    }
                </style>
            </head>
            <body>
                <div class="certificate">
                    <div class="college-name">🎓 GOVERNMENT ARTS & SCIENCE COLLEGE (AUTONOMOUS)</div>
                    <div class="college-location">SALEM - 636007, TAMIL NADU</div>
                    <div class="department-header">DEPARTMENT OF ' . strtoupper($cert['department']) . '</div>
                    
                    <h1>Certificate of Participation</h1>
                    <div class="subtitle">This is proudly presented to</div>
                    <div class="content">
                        <div class="student-name">' . $cert['student_name'] . '</div>
                        <div>Register Number: ' . $cert['reg_no'] . '</div>
                        <div class="dept-badge">' . $cert['department'] . '</div>
                        <br>
                        <div>for successfully participating in</div>
                        <div class="event-name">' . $cert['event_title'] . '</div>
                        <div>held on ' . date('d F Y', strtotime($cert['event_date'])) . '</div>
                    </div>
                    <div class="footer">
                        <div class="signature">
                            <div>__________________</div>
                            <div>Event Coordinator</div>
                            <div>Department of ' . $cert['department'] . '</div>
                        </div>
                        <div class="signature">
                            <div>__________________</div>
                            <div>HOD</div>
                            <div>GAC (Autonomous), Salem-7</div>
                        </div>
                    </div>
                    <div class="verification">
                        Certificate No: ' . $cert['certificate_no'] . '<br>
                        Verification Code: ' . $cert['verification_code'] . '<br>
                        Issued on: ' . date('d F Y', strtotime($cert['issue_date'])) . '
                    </div>
                    <div class="seal">🔵</div>
                </div>
            </body>
            </html>';
            
            file_put_contents($filename, $html);
        }
        
        // Create ZIP file
        $zip_file = 'certificates_' . $event_title . '_' . date('Y-m-d') . '.zip';
        
        $zip = new ZipArchive();
        if ($zip->open($zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            $files = glob($temp_dir . '/*');
            foreach ($files as $file) {
                $zip->addFile($file, basename($file));
            }
            $zip->close();
            
            // Clean up temp directory
            array_map('unlink', glob("$temp_dir/*.*"));
            rmdir($temp_dir);
            
            // Download the ZIP file
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zip_file . '"');
            header('Content-Length: ' . filesize($zip_file));
            readfile($zip_file);
            
            // Delete the ZIP file after download
            unlink($zip_file);
            exit;
        } else {
            $error = "❌ Failed to create ZIP file!";
        }
    } else {
        $error = "❌ No certificates found for this event!";
        // Clean up temp directory
        if (file_exists($temp_dir)) {
            array_map('unlink', glob("$temp_dir/*.*"));
            rmdir($temp_dir);
        }
    }
}

// 🎫 Certificate Management Page with Multiple Generation
if ($page == 'certificate_management' && isset($_SESSION['role']) && $_SESSION['role'] == 'admin') {
    $event_id = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
    
    if ($event_id > 0) {
        $event = $conn->query("SELECT * FROM events WHERE id = $event_id")->fetch_assoc();
        $students = $conn->query("SELECT s.*, r.id as registration_id, r.attendance_status, 
                                         r.certificate_issued, r.certificate_no
                                  FROM students s
                                  JOIN registrations r ON s.id = r.student_id
                                  WHERE r.event_id = $event_id AND s.status = 'active'
                                  ORDER BY s.name");
    } else {
        $events = $conn->query("SELECT e.*, COUNT(r.id) as registered_count,
                                       SUM(CASE WHEN r.certificate_issued = 1 THEN 1 ELSE 0 END) as certificate_count
                                FROM events e
                                LEFT JOIN registrations r ON e.id = r.event_id
                                GROUP BY e.id
                                ORDER BY e.event_date DESC");
    }
}

// 📊 Export Excel Report
if (isset($_GET['export_report'])) {
    $type = $_GET['type'] ?? 'event';
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="event_report_'.date('Y-m-d').'.xls"');
    
    if ($type == 'event' && $id > 0) {
        $event = $conn->query("SELECT * FROM events WHERE id = $id")->fetch_assoc();
        $participants = $conn->query("SELECT s.reg_no, s.name, s.department, s.email, 
                                     r.registration_date, r.attendance_status, r.certificate_issued,
                                     r.certificate_no
                                     FROM registrations r
                                     JOIN students s ON r.student_id = s.id
                                     WHERE r.event_id = $id AND r.status = 'approved'");
        
        echo "📅 EVENT PARTICIPATION REPORT\n";
        echo "Event: " . $event['title'] . "\n";
        echo "Date: " . $event['event_date'] . "\n";
        echo "Venue: " . $event['venue'] . "\n\n";
        
        echo "Register No\tName\tDepartment\tEmail\tRegistration Date\tAttendance\tCertificate\tCertificate No\n";
        while($p = $participants->fetch_assoc()) {
            echo $p['reg_no'] . "\t" . $p['name'] . "\t" . $p['department'] . "\t" . 
                 $p['email'] . "\t" . $p['registration_date'] . "\t" . 
                 $p['attendance_status'] . "\t" . ($p['certificate_issued'] ? 'Yes' : 'No') . "\t" . 
                 ($p['certificate_no'] ?? 'N/A') . "\n";
        }
    }
    exit;
}

// 📥 Download Certificate Template - UPDATED WITH YOUR CHANGES
if (isset($_GET['download_certificate'])) {
    $cert_id = intval($_GET['download_certificate']);
    
    $cert = $conn->query("SELECT c.*, e.title as event_title, e.event_date, 
                          s.name as student_name, s.reg_no, s.department,
                          a.full_name as issued_by_name
                          FROM certificates c
                          JOIN events e ON c.event_id = e.id
                          JOIN students s ON c.student_id = s.id
                          LEFT JOIN admin a ON c.issued_by = a.id
                          WHERE c.id = $cert_id")->fetch_assoc();
    
    if ($cert) {
        header('Content-Type: text/html');
        header('Content-Disposition: attachment; filename="certificate_' . $cert['certificate_no'] . '.html"');
        
        echo '<!DOCTYPE html>
        <html>
        <head>
            <title>Certificate of Participation</title>
            <style>
                body {
                    font-family: "Times New Roman", serif;
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    min-height: 100vh;
                    margin: 0;
                    padding: 20px;
                }
                .certificate {
                    width: 1000px;
                    height: 700px;
                    background: white;
                    border: 20px solid #764ba2;
                    padding: 40px;
                    position: relative;
                    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                    border-radius: 20px;
                }
                .certificate::before {
                    content: "🎓";
                    font-size: 80px;
                    position: absolute;
                    top: 20px;
                    left: 20px;
                    opacity: 0.1;
                }
                .certificate::after {
                    content: "🎓";
                    font-size: 80px;
                    position: absolute;
                    bottom: 20px;
                    right: 20px;
                    opacity: 0.1;
                }
                .college-name {
                    text-align: center;
                    font-size: 28px;
                    color: #764ba2;
                    font-weight: bold;
                    margin-bottom: 5px;
                    text-transform: uppercase;
                }
                .college-location {
                    text-align: center;
                    font-size: 16px;
                    color: #667eea;
                    margin-bottom: 5px;
                }
                .department-header {
                    text-align: center;
                    font-size: 22px;
                    color: #764ba2;
                    font-weight: bold;
                    margin-bottom: 15px;
                    padding-bottom: 10px;
                    border-bottom: 2px solid #667eea;
                    text-transform: uppercase;
                    letter-spacing: 2px;
                }
                h1 {
                    color: #764ba2;
                    font-size: 48px;
                    text-align: center;
                    margin-bottom: 20px;
                    text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
                }
                .subtitle {
                    text-align: center;
                    font-size: 24px;
                    color: #667eea;
                    border-bottom: 2px solid #764ba2;
                    padding-bottom: 20px;
                }
                .content {
                    text-align: center;
                    font-size: 20px;
                    margin: 40px 0;
                    line-height: 2;
                }
                .student-name {
                    font-size: 36px;
                    color: #764ba2;
                    font-weight: bold;
                    margin: 20px 0;
                    text-transform: uppercase;
                }
                .dept-name {
                    font-size: 24px;
                    color: #667eea;
                    font-weight: bold;
                    margin: 10px 0;
                }
                .event-name {
                    font-size: 28px;
                    color: #764ba2;
                    font-weight: bold;
                }
                .footer {
                    display: flex;
                    justify-content: space-between;
                    margin-top: 60px;
                    padding-top: 20px;
                    border-top: 2px solid #764ba2;
                }
                .signature {
                    text-align: center;
                }
                .verification {
                    position: absolute;
                    bottom: 30px;
                    right: 40px;
                    font-size: 12px;
                    color: gray;
                }
                .seal {
                    font-size: 60px;
                    position: absolute;
                    right: 80px;
                    bottom: 100px;
                    opacity: 0.2;
                }
                .dept-badge {
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    color: white;
                    padding: 5px 20px;
                    border-radius: 50px;
                    display: inline-block;
                    margin: 10px 0;
                }
                .college-seal {
                    position: absolute;
                    top: 50px;
                    right: 50px;
                    font-size: 40px;
                    opacity: 0.1;
                }
            </style>
        </head>
        <body>
            <div class="certificate">
                <div class="college-name">🎓 GOVERNMENT ARTS & SCIENCE COLLEGE (AUTONOMOUS)</div>
                <div class="college-location">SALEM - 636007, TAMIL NADU</div>
                <div class="department-header">DEPARTMENT OF ' . strtoupper($cert['department']) . '</div>
                
                <h1>Certificate of Participation</h1>
                <div class="subtitle">This is proudly presented to</div>
                <div class="content">
                    <div class="student-name">' . $cert['student_name'] . '</div>
                    <div>Register Number: ' . $cert['reg_no'] . '</div>
                    <div class="dept-badge">' . $cert['department'] . '</div>
                    <br>
                    <div>for successfully participating in</div>
                    <div class="event-name">' . $cert['event_title'] . '</div>
                    <div>held on ' . date('d F Y', strtotime($cert['event_date'])) . '</div>
                </div>
                <div class="footer">
                    <div class="signature">
                        <div>__________________</div>
                        <div>Event Coordinator</div>
                        <div>Department of ' . $cert['department'] . '</div>
                    </div>
                    <div class="signature">
                        <div>__________________</div>
                        <div>HOD</div>
                        <div>GAC (Autonomous), Salem-7</div>
                    </div>
                </div>
                <div class="verification">
                    Certificate No: ' . $cert['certificate_no'] . '<br>
                    Verification Code: ' . $cert['verification_code'] . '<br>
                    Issued on: ' . date('d F Y', strtotime($cert['issue_date'])) . '
                </div>
                <div class="seal">🔵</div>
            </div>
        </body>
        </html>';
        exit;
    }
}

// 👁️ View Attendance Excel Format
if (isset($_GET['view_attendance_format'])) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="attendance_template.csv"');
    
    echo "Register No,Name,Department,Email,Status\n";
    echo "REG001,John Doe,Computer Science,john@college.edu,present\n";
    echo "REG002,Jane Smith,Information Technology,jane@college.edu,absent\n";
    echo "REG003,Mike Johnson,Electronics,mike@college.edu,late\n";
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎓 College Event Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }
        .navbar {
            background: rgba(255,255,255,0.98) !important;
            box-shadow: 0 2px 20px rgba(0,0,0,0.1);
            backdrop-filter: blur(10px);
        }
        .navbar-brand { 
            font-size: 1.8rem; 
            font-weight: bold; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .nav-link { 
            color: #555 !important; 
            font-weight: 500; 
            transition: 0.3s;
            position: relative;
        }
        .nav-link:hover { 
            color: #764ba2 !important; 
            transform: translateY(-2px); 
        }
        .nav-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            width: 0;
            height: 2px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: 0.3s;
            transform: translateX(-50%);
        }
        .nav-link:hover::after {
            width: 80%;
        }
        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            background: rgba(255,255,255,0.98);
            backdrop-filter: blur(10px);
            margin-bottom: 30px;
            overflow: hidden;
        }
        .card:hover { 
            transform: translateY(-15px) scale(1.02); 
            box-shadow: 0 30px 70px rgba(0,0,0,0.2); 
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: bold;
            border-radius: 20px 20px 0 0 !important;
            padding: 20px 25px;
            font-size: 1.3rem;
            border-bottom: none;
        }
        .btn {
            border-radius: 12px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }
        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.2);
            transition: 0.3s;
        }
        .btn:hover::before {
            left: 0;
        }
        .btn-primary { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            border: none; 
        }
        .btn-primary:hover { 
            transform: translateY(-3px); 
            box-shadow: 0 10px 25px rgba(102,126,234,0.5); 
        }
        .btn-success { 
            background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%); 
            border: none; 
            color: #333;
        }
        .btn-danger { 
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); 
            border: none; 
        }
        .btn-warning {
            background: linear-gradient(135deg, #ffe985 0%, #fa742b 100%);
            border: none;
            color: #333;
        }
        .btn-info {
            background: linear-gradient(135deg, #a1c4fd 0%, #c2e9fb 100%);
            border: none;
            color: #333;
        }
        .dashboard-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 20px;
            position: relative;
            overflow: hidden;
        }
        .dashboard-card::before {
            content: '🎓';
            font-size: 80px;
            position: absolute;
            bottom: -20px;
            right: -20px;
            opacity: 0.2;
            transform: rotate(-15deg);
        }
        .stat-icon { 
            font-size: 3.5rem; 
            opacity: 0.3; 
            position: absolute; 
            right: 25px; 
            top: 20px; 
            transition: 0.3s;
        }
        .dashboard-card:hover .stat-icon {
            transform: scale(1.2);
            opacity: 0.5;
        }
        .table {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 25px rgba(0,0,0,0.05);
        }
        .table thead { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
        }
        .table thead th {
            border-bottom: none;
            padding: 15px;
        }
        .alert { 
            border-radius: 15px; 
            border: none;
            animation: slideIn 0.5s;
        }
        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        .footer {
            background: rgba(255,255,255,0.98);
            padding: 30px;
            text-align: center;
            margin-top: 50px;
            border-radius: 30px 30px 0 0;
            backdrop-filter: blur(10px);
        }
        .emoji-icon { margin-right: 10px; }
        .event-badge {
            background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);
            padding: 8px 20px;
            border-radius: 50px;
            color: #333;
            font-weight: 600;
            display: inline-block;
        }
        .pending-badge {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-weight: 600;
        }
        .certificate-badge {
            background: linear-gradient(135deg, #ffd89b 0%, #19547b 100%);
            color: white;
            padding: 8px 20px;
            border-radius: 50px;
            font-weight: 600;
        }
        .progress {
            height: 10px;
            border-radius: 5px;
            margin-top: 10px;
        }
        .progress-bar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 5px;
        }
        .attendance-present { color: #28a745; font-weight: bold; }
        .attendance-absent { color: #dc3545; font-weight: bold; }
        .attendance-late { color: #ffc107; font-weight: bold; }
        
        /* Certificate Preview */
        .certificate-preview {
            background: white;
            padding: 30px;
            border-radius: 15px;
            border: 3px solid #764ba2;
            position: relative;
        }
        .certificate-preview::before {
            content: '🎓';
            font-size: 100px;
            position: absolute;
            top: 20px;
            left: 20px;
            opacity: 0.1;
        }
        
        /* Loading Animation */
        .loader {
            border: 5px solid #f3f3f3;
            border-top: 5px solid #764ba2;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Hover Effects */
        .hover-scale {
            transition: transform 0.3s;
        }
        .hover-scale:hover {
            transform: scale(1.05);
        }
        
        /* Gradient Text */
        .gradient-text {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: bold;
        }
        
        /* Checkbox styling */
        .student-checkbox {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        .select-all-container {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 10px;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <!-- 🎪 Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-graduation-cap emoji-icon"></i>EventMaster
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <?php if(isset($_SESSION['role'])): ?>
                        <?php if($_SESSION['role'] == 'admin'): ?>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=events"><i class="fas fa-calendar-alt"></i> Events</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=students"><i class="fas fa-users"></i> Students</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=pending_students"><i class="fas fa-clock"></i> Pending</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=reports"><i class="fas fa-chart-bar"></i> Reports</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=certificates"><i class="fas fa-certificate"></i> Certificates</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=bulk_certificates"><i class="fas fa-layer-group"></i> Bulk Certificates</a></li>
                        <?php else: ?>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=student_dashboard"><i class="fas fa-home"></i> Dashboard</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=available_events"><i class="fas fa-calendar-check"></i> Events</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=my_registrations"><i class="fas fa-clipboard-list"></i> My Events</a></li>
                            <li class="nav-item"><a class="nav-link" href="index.php?page=my_certificates"><i class="fas fa-certificate"></i> Certificates</a></li>
                        <?php endif; ?>
                        <li class="nav-item"><a class="nav-link" href="index.php?action=logout"><i class="fas fa-sign-out-alt"></i> Logout (<?= $_SESSION['username'] ?>)</a></li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home"></i> Home</a></li>
                        <li class="nav-item"><a class="nav-link" href="index.php?page=login"><i class="fas fa-sign-in-alt"></i> Login</a></li>
                        <li class="nav-item"><a class="nav-link" href="index.php?page=register"><i class="fas fa-user-plus"></i> Register</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-5">
        <?php if(isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> <?= $success ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if(isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- 🏠 Home Page -->
        <?php if($page == 'home' && !isset($_SESSION['role'])): ?>
            <div class="row min-vh-100 align-items-center">
                <div class="col-md-6">
                    <div class="card p-5 animate__animated animate__fadeInLeft">
                        <h1 class="display-4 mb-4"><i class="fas fa-graduation-cap gradient-text"></i> College Event Management</h1>
                        <p class="lead mb-4">✨ Streamline your college events, registrations, attendance tracking, and certificate generation with our comprehensive system.</p>
                        <div class="d-flex gap-3">
                            <a href="index.php?page=login" class="btn btn-primary btn-lg"><i class="fas fa-sign-in-alt"></i> Login</a>
                            <a href="index.php?page=register" class="btn btn-success btn-lg"><i class="fas fa-user-plus"></i> Register</a>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card p-4 animate__animated animate__fadeInRight">
                        <div id="demoCarousel" class="carousel slide" data-bs-ride="carousel">
                            <div class="carousel-inner">
                                <div class="carousel-item active">
                                    <img src="https://cdn-icons-png.flaticon.com/512/3135/3135715.png" alt="Event Management" class="img-fluid">
                                </div>
                                <div class="carousel-item">
                                    <img src="https://cdn-icons-png.flaticon.com/512/2972/2972342.png" alt="Certificates" class="img-fluid">
                                </div>
                                <div class="carousel-item">
                                    <img src="https://cdn-icons-png.flaticon.com/512/3050/3050525.png" alt="Attendance" class="img-fluid">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div id="features" class="row mt-5">
                <div class="col-md-3">
                    <div class="card text-center p-4 h-100 hover-scale">
                        <i class="fas fa-calendar-alt fa-4x text-primary mb-3"></i>
                        <h3>Event Management</h3>
                        <p>Create, edit, and manage events with ease</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center p-4 h-100 hover-scale">
                        <i class="fas fa-users fa-4x text-success mb-3"></i>
                        <h3>Student Management</h3>
                        <p>Add students with photos and track participation</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center p-4 h-100 hover-scale">
                        <i class="fas fa-clipboard-check fa-4x text-info mb-3"></i>
                        <h3>Attendance Tracking</h3>
                        <p>Mark attendance and generate reports</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center p-4 h-100 hover-scale">
                        <i class="fas fa-certificate fa-4x text-warning mb-3"></i>
                        <h3>Certificates</h3>
                        <p>Generate and download digital certificates</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 📝 Registration Page -->
        <?php if($page == 'register' && !isset($_SESSION['role'])): ?>
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card animate__animated animate__fadeInUp">
                        <div class="card-header text-center">
                            <h3><i class="fas fa-user-graduate"></i> Student Registration</h3>
                            <p class="text-white-50 mb-0">Create your account - Admin approval required</p>
                        </div>
                        <div class="card-body p-5">
                            <form method="POST" enctype="multipart/form-data">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><i class="fas fa-id-card"></i> Register Number *</label>
                                        <input type="text" name="reg_no" class="form-control form-control-lg" placeholder="e.g., REG2024001" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><i class="fas fa-user"></i> Full Name *</label>
                                        <input type="text" name="name" class="form-control form-control-lg" placeholder="Enter your full name" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><i class="fas fa-building"></i> Department *</label>
                                        <select name="department" class="form-control form-control-lg" required>
                                            <option value="">Select Department</option>
                                            <option value="mathematice">mathematice</option>
                                            <option value="computer application (BCA)">computer application (BCA)</option>
                                            <option value="statistics">statistics </option>
                                            <option value="computer science">computer science</option>
                                            <option value="english"> english </option>
                                            <option value="tamil">tamil</option>
                                            <option value="chemistry">chemistry</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><i class="fas fa-envelope"></i> Email *</label>
                                        <input type="email" name="email" class="form-control form-control-lg" placeholder="your@email.com" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><i class="fas fa-phone"></i> Phone Number</label>
                                        <input type="text" name="phone" class="form-control form-control-lg" placeholder="9876543210">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label"><i class="fas fa-lock"></i> Password *</label>
                                        <input type="password" name="password" class="form-control form-control-lg" placeholder="Create password" required>
                                    </div>
                                    <div class="col-md-12 mb-4">
                                        <label class="form-label"><i class="fas fa-camera"></i> Profile Photo (Optional)</label>
                                        <input type="file" name="photo" class="form-control form-control-lg" accept="image/*">
                                        <small class="text-muted">Upload your photo for profile</small>
                                    </div>
                                </div>
                                
                                <div class="form-check mb-4">
                                    <input class="form-check-input" type="checkbox" id="terms" required>
                                    <label class="form-check-label" for="terms">
                                        I agree to the <a href="#">Terms and Conditions</a> and confirm that the information provided is correct
                                    </label>
                                </div>
                                
                                <button type="submit" name="register_student" class="btn btn-primary btn-lg w-100">
                                    <i class="fas fa-user-check"></i> Register Account
                                </button>
                                
                                <div class="text-center mt-4">
                                    <p class="mb-0">Already have an account? <a href="index.php?page=login" class="text-primary">Login here</a></p>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 🔐 Login Page -->
        <?php if($page == 'login' && !isset($_SESSION['role'])): ?>
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="card animate__animated animate__fadeInUp">
                        <div class="card-header text-center">
                            <h3><i class="fas fa-lock"></i> Login Portal</h3>
                        </div>
                        <div class="card-body p-5">
                            <form method="POST">
                                <div class="mb-4">
                                    <label class="form-label"><i class="fas fa-user"></i> Username / Register No</label>
                                    <input type="text" name="username" class="form-control form-control-lg" required>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label"><i class="fas fa-key"></i> Password</label>
                                    <input type="password" name="password" class="form-control form-control-lg" required>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label"><i class="fas fa-user-tag"></i> Login As</label>
                                    <select name="role" class="form-control form-control-lg">
                                        <option value="admin">👑 Admin</option>
                                        <option value="student" selected>🎓 Student</option>
                                    </select>
                                </div>
                                <button type="submit" name="login" class="btn btn-primary btn-lg w-100">
                                    <i class="fas fa-sign-in-alt"></i> Login
                                </button>
                            </form>
                            <hr class="my-4">
                            <div class="text-center">
                                <p class="mb-2">New Student? <a href="index.php?page=register" class="text-primary">Register here</a></p>
                                <p class="text-muted mt-3">Demo Credentials:</p>
                                <div class="row">
                                    <div class="col-6">
                                        <span class="event-badge">👑 Admin: admin / admin123</span>
                                    </div>
                                    <div class="col-6">
                                        <span class="event-badge">🎓 Student: REG001 / student123</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 👑 Admin Dashboard -->
        <?php if($page == 'dashboard' && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $total_events = $conn->query("SELECT COUNT(*) as count FROM events")->fetch_assoc()['count'];
            $total_students = $conn->query("SELECT COUNT(*) as count FROM students WHERE status = 'active'")->fetch_assoc()['count'];
            $pending_students = $conn->query("SELECT COUNT(*) as count FROM students WHERE status = 'pending'")->fetch_assoc()['count'];
            $total_registrations = $conn->query("SELECT COUNT(*) as count FROM registrations")->fetch_assoc()['count'];
            $total_certificates = $conn->query("SELECT COUNT(*) as count FROM certificates")->fetch_assoc()['count'];
            $upcoming = $conn->query("SELECT * FROM events WHERE event_date >= CURDATE() ORDER BY event_date ASC LIMIT 5");
        ?>
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="text-white"><i class="fas fa-tachometer-alt"></i> Admin Dashboard</h2>
                    <p class="text-white-50">Welcome back, <?= $_SESSION['username'] ?>! Here's your overview.</p>
                </div>
            </div>
            
            <div class="row mb-5">
                <div class="col-md-2 mb-3">
                    <div class="dashboard-card position-relative">
                        <h2><?= $total_events ?></h2>
                        <p class="mb-0">Total Events</p>
                        <i class="fas fa-calendar-alt stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-2 mb-3">
                    <div class="dashboard-card position-relative" style="background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);">
                        <h2><?= $total_students ?></h2>
                        <p class="mb-0">Active Students</p>
                        <i class="fas fa-users stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-2 mb-3">
                    <div class="dashboard-card position-relative" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                        <h2><?= $pending_students ?></h2>
                        <p class="mb-0">Pending Approval</p>
                        <i class="fas fa-clock stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-2 mb-3">
                    <div class="dashboard-card position-relative" style="background: linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%);">
                        <h2><?= $total_registrations ?></h2>
                        <p class="mb-0">Registrations</p>
                        <i class="fas fa-clipboard-list stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-2 mb-3">
                    <div class="dashboard-card position-relative" style="background: linear-gradient(135deg, #ffd89b 0%, #19547b 100%);">
                        <h2><?= $total_certificates ?></h2>
                        <p class="mb-0">Certificates</p>
                        <i class="fas fa-certificate stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-2 mb-3">
                    <div class="dashboard-card position-relative" style="background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);">
                        <h2><?= date('d M') ?></h2>
                        <p class="mb-0">Current Date</p>
                        <i class="fas fa-calendar stat-icon"></i>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-calendar"></i> Upcoming Events
                        </div>
                        <div class="card-body">
                            <?php if($upcoming->num_rows > 0): ?>
                                <div class="list-group">
                                    <?php while($event = $upcoming->fetch_assoc()): ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <div>
                                                <h5><?= $event['title'] ?></h5>
                                                <p class="mb-1"><?= substr($event['description'], 0, 100) ?>...</p>
                                                <small>📍 <?= $event['venue'] ?></small>
                                            </div>
                                            <span class="event-badge"><?= date('d M Y', strtotime($event['event_date'])) ?></span>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                                    <p class="text-muted">🎉 No upcoming events</p>
                                    <a href="index.php?page=events" class="btn btn-primary">Create Event</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-chart-line"></i> Quick Actions
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-6">
                                    <a href="index.php?page=events" class="btn btn-primary w-100 p-3">
                                        <i class="fas fa-plus-circle"></i> Create Event
                                    </a>
                                </div>
                                <div class="col-6">
                                    <a href="index.php?page=students" class="btn btn-success w-100 p-3">
                                        <i class="fas fa-user-plus"></i> Add Student
                                    </a>
                                </div>
                                <?php if($pending_students > 0): ?>
                                <div class="col-6">
                                    <a href="index.php?page=pending_students" class="btn btn-warning w-100 p-3">
                                        <i class="fas fa-clock"></i> Approve (<?= $pending_students ?>)
                                    </a>
                                </div>
                                <?php endif; ?>
                                <div class="col-6">
                                    <a href="index.php?page=reports" class="btn btn-info w-100 p-3">
                                        <i class="fas fa-download"></i> Reports
                                    </a>
                                </div>
                                <div class="col-6">
                                    <a href="index.php?page=certificates" class="btn btn-secondary w-100 p-3">
                                        <i class="fas fa-certificate"></i> Certificates
                                    </a>
                                </div>
                                <div class="col-6">
                                    <a href="index.php?view_attendance_format=1" class="btn btn-dark w-100 p-3">
                                        <i class="fas fa-file-excel"></i> Template
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card mt-4">
                        <div class="card-header">
                            <i class="fas fa-chart-pie"></i> System Status
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label>Event Capacity Usage</label>
                                <div class="progress">
                                    <?php 
                                    $capacity_used = $conn->query("SELECT SUM(current_participants) as used, SUM(max_participants) as total FROM events")->fetch_assoc();
                                    $percentage = $capacity_used['total'] > 0 ? round(($capacity_used['used'] / $capacity_used['total']) * 100) : 0;
                                    ?>
                                    <div class="progress-bar" style="width: <?= $percentage ?>%"><?= $percentage ?>%</div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label>Attendance Rate</label>
                                <div class="progress">
                                    <?php 
                                    $attendance_rate = $conn->query("SELECT 
                                        (SELECT COUNT(*) FROM attendance WHERE status = 'present') * 100 / 
                                        NULLIF((SELECT COUNT(*) FROM attendance), 0) as rate")->fetch_assoc();
                                    $rate = round($attendance_rate['rate'] ?? 0);
                                    ?>
                                    <div class="progress-bar" style="width: <?= $rate ?>%"><?= $rate ?>%</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 🎓 Student Dashboard -->
        <?php if($page == 'student_dashboard' && isset($_SESSION['role']) && $_SESSION['role'] == 'student'): 
            $student_id = $_SESSION['user_id'];
            $my_regs = $conn->query("SELECT COUNT(*) as count FROM registrations WHERE student_id = $student_id")->fetch_assoc()['count'];
            $my_certs = $conn->query("SELECT COUNT(*) as count FROM certificates WHERE student_id = $student_id")->fetch_assoc()['count'];
            $my_attendance = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE student_id = $student_id AND status = 'present'")->fetch_assoc()['count'];
            
            $upcoming_student = $conn->query("SELECT e.*, r.registration_date 
                                             FROM events e 
                                             JOIN registrations r ON e.id = r.event_id 
                                             WHERE r.student_id = $student_id 
                                             AND e.event_date >= CURDATE() 
                                             ORDER BY e.event_date ASC LIMIT 5");
        ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card p-4">
                        <div class="d-flex align-items-center">
                            <?php 
                            $student_photo = $conn->query("SELECT photo FROM students WHERE id = $student_id")->fetch_assoc()['photo'];
                            ?>
                            <?php if($student_photo): ?>
                                <img src="<?= $student_photo ?>" alt="Profile" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; margin-right: 20px;">
                            <?php else: ?>
                                <i class="fas fa-user-circle fa-4x text-primary" style="margin-right: 20px;"></i>
                            <?php endif; ?>
                            <div>
                                <h2>Welcome back, <?= $_SESSION['username'] ?>! 👋</h2>
                                <p class="lead mb-0">Register No: <?= $_SESSION['reg_no'] ?></p>
                                <span class="event-badge"><i class="fas fa-certificate"></i> <?= $my_certs ?> Certificates</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row mb-4">
                <div class="col-md-4 mb-3">
                    <div class="dashboard-card">
                        <h2><?= $my_regs ?></h2>
                        <p>Registered Events</p>
                        <i class="fas fa-calendar-check stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="dashboard-card" style="background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);">
                        <h2><?= $my_attendance ?></h2>
                        <p>Present Events</p>
                        <i class="fas fa-check-circle stat-icon"></i>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="dashboard-card" style="background: linear-gradient(135deg, #ffd89b 0%, #19547b 100%);">
                        <h2><?= $my_certs ?></h2>
                        <p>Certificates</p>
                        <i class="fas fa-certificate stat-icon"></i>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-calendar"></i> My Upcoming Events
                        </div>
                        <div class="card-body">
                            <?php if($upcoming_student->num_rows > 0): ?>
                                <div class="list-group">
                                    <?php while($event = $upcoming_student->fetch_assoc()): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between">
                                                <h5><?= $event['title'] ?></h5>
                                                <span class="event-badge"><?= date('d M Y', strtotime($event['event_date'])) ?></span>
                                            </div>
                                            <p class="mb-1">📍 <?= $event['venue'] ?></p>
                                            <small>Registered: <?= date('d M Y', strtotime($event['registration_date'])) ?></small>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-center my-5">✨ No upcoming events.</p>
                                <div class="text-center">
                                    <a href="index.php?page=available_events" class="btn btn-primary">Browse Events</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-certificate"></i> Recent Certificates
                        </div>
                        <div class="card-body">
                            <?php 
                            $recent_certs = $conn->query("SELECT c.*, e.title as event_title 
                                                         FROM certificates c
                                                         JOIN events e ON c.event_id = e.id
                                                         WHERE c.student_id = $student_id
                                                         ORDER BY c.issue_date DESC LIMIT 5");
                            ?>
                            <?php if($recent_certs->num_rows > 0): ?>
                                <div class="list-group">
                                    <?php while($cert = $recent_certs->fetch_assoc()): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6><?= $cert['event_title'] ?></h6>
                                                    <small>Certificate No: <?= $cert['certificate_no'] ?></small>
                                                </div>
                                                <a href="index.php?download_certificate=<?= $cert['id'] ?>" class="btn btn-sm btn-success">
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-center my-5">🎫 No certificates yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- ⏳ Pending Students Approval -->
        <?php if($page == 'pending_students' && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $pending = $conn->query("SELECT * FROM students WHERE status = 'pending' ORDER BY created_at DESC");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-clock"></i> Pending Student Approvals
                        </div>
                        <div class="card-body">
                            <?php if($pending->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover datatable">
                                        <thead>
                                            <tr>
                                                <th>Photo</th>
                                                <th>Register No</th>
                                                <th>Name</th>
                                                <th>Department</th>
                                                <th>Email</th>
                                                <th>Phone</th>
                                                <th>Registered On</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while($student = $pending->fetch_assoc()): ?>
                                                <tr>
                                                    <td>
                                                        <?php if($student['photo']): ?>
                                                            <img src="<?= $student['photo'] ?>" alt="Student" style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover;">
                                                        <?php else: ?>
                                                            <i class="fas fa-user-circle fa-3x text-primary"></i>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><strong><?= $student['reg_no'] ?></strong></td>
                                                    <td><?= $student['name'] ?></td>
                                                    <td><?= $student['department'] ?></td>
                                                    <td><?= $student['email'] ?></td>
                                                    <td><?= $student['phone'] ?? 'N/A' ?></td>
                                                    <td><?= date('d M Y', strtotime($student['created_at'])) ?></td>
                                                    <td>
                                                        <a href="index.php?approve_student=<?= $student['id'] ?>" class="btn btn-sm btn-success" onclick="return confirm('Approve this student?')">
                                                            <i class="fas fa-check-circle"></i> Approve
                                                        </a>
                                                        <a href="index.php?reject_student=<?= $student['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Reject this registration?')">
                                                            <i class="fas fa-times-circle"></i> Reject
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                                    <h4>No Pending Approvals</h4>
                                    <p class="text-muted">All student registrations have been processed.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 📅 Event Management -->
        <?php if($page == 'events' && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $events = $conn->query("SELECT e.*, COUNT(r.id) as reg_count,
                                   COUNT(DISTINCT c.id) as cert_count
                                   FROM events e 
                                   LEFT JOIN registrations r ON e.id = r.event_id 
                                   LEFT JOIN certificates c ON e.id = c.event_id
                                   GROUP BY e.id 
                                   ORDER BY e.event_date DESC");
        ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-calendar-alt"></i> Event Management</span>
                            <div>
                                <button type="button" class="btn btn-light me-2" data-bs-toggle="modal" data-bs-target="#addEventModal">
                                    <i class="fas fa-plus"></i> Add Event
                                </button>
                                <a href="index.php?export_report=1&type=all" class="btn btn-success">
                                    <i class="fas fa-file-excel"></i> Export All
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover datatable">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Title</th>
                                            <th>Date</th>
                                            <th>Venue</th>
                                            <th>Registrations</th>
                                            <th>Attendance</th>
                                            <th>Certificates</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($event = $events->fetch_assoc()): 
                                            $attendance_count = $conn->query("SELECT COUNT(DISTINCT student_id) as count 
                                                                            FROM attendance WHERE event_id = {$event['id']} 
                                                                            AND status = 'present'")->fetch_assoc()['count'];
                                        ?>
                                            <tr>
                                                <td>#<?= $event['id'] ?></td>
                                                <td><strong><?= $event['title'] ?></strong></td>
                                                <td><?= date('d M Y', strtotime($event['event_date'])) ?></td>
                                                <td><?= $event['venue'] ?></td>
                                                <td><span class="event-badge"><?= $event['reg_count'] ?> / <?= $event['max_participants'] ?></span></td>
                                                <td><span class="badge bg-info"><?= $attendance_count ?> Present</span></td>
                                                <td><span class="badge bg-warning"><?= $event['cert_count'] ?> Issued</span></td>
                                                <td>
                                                    <?php if($event['event_date'] > date('Y-m-d')): ?>
                                                        <span class="badge bg-success">Upcoming</span>
                                                    <?php elseif($event['event_date'] == date('Y-m-d')): ?>
                                                        <span class="badge bg-warning">Today</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Completed</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group">
                                                        <a href="index.php?page=attendance&event_id=<?= $event['id'] ?>" class="btn btn-sm btn-info" title="Mark Attendance">
                                                            <i class="fas fa-check-circle"></i>
                                                        </a>
                                                        <a href="index.php?export_report=1&type=event&id=<?= $event['id'] ?>" class="btn btn-sm btn-success" title="Download Report">
                                                            <i class="fas fa-file-excel"></i>
                                                        </a>
                                                        <a href="index.php?bulk_certificates&event_id=<?= $event['id'] ?>" class="btn btn-sm btn-warning" title="Generate Bulk Certificates">
                                                            <i class="fas fa-layer-group"></i>
                                                        </a>
                                                        <a href="index.php?delete_event=<?= $event['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this event?')" title="Delete">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ➕ Add Event Modal -->
            <div class="modal fade" id="addEventModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Create New Event</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label>Event Title *</label>
                                        <input type="text" name="title" class="form-control" required>
                                    </div>
                                    <div class="col-md-12 mb-3">
                                        <label>Description *</label>
                                        <textarea name="description" class="form-control" rows="3" required></textarea>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label>Event Date *</label>
                                        <input type="date" name="event_date" class="form-control" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label>Venue *</label>
                                        <input type="text" name="venue" class="form-control" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label>Max Participants</label>
                                        <input type="number" name="max_participants" class="form-control" value="100">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="add_event" class="btn btn-primary">Create Event</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 📊 Attendance Management -->
        <?php if($page == 'attendance' && isset($_GET['event_id']) && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $event_id = intval($_GET['event_id']);
            $event = $conn->query("SELECT * FROM events WHERE id = $event_id")->fetch_assoc();
            $registered_students = $conn->query("SELECT s.*, a.status as attendance_status, r.certificate_issued, r.id as registration_id
                                                FROM students s 
                                                JOIN registrations r ON s.id = r.student_id 
                                                LEFT JOIN attendance a ON s.id = a.student_id AND a.event_id = $event_id AND a.marked_date = CURDATE()
                                                WHERE r.event_id = $event_id AND s.status = 'active'
                                                ORDER BY s.reg_no");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-clipboard-check"></i> Mark Attendance - <?= $event['title'] ?></span>
                            <div>
                                <button class="btn btn-light" data-bs-toggle="collapse" data-bs-target="#excelUpload">
                                    <i class="fas fa-file-excel"></i> Upload Excel
                                </button>
                                <a href="index.php?view_attendance_format=1" class="btn btn-info">
                                    <i class="fas fa-download"></i> Template
                                </a>
                                <a href="index.php?export_report=1&type=event&id=<?= $event_id ?>" class="btn btn-success">
                                    <i class="fas fa-download"></i> Download Report
                                </a>
                                <a href="index.php?bulk_certificates&event_id=<?= $event_id ?>" class="btn btn-warning">
                                    <i class="fas fa-layer-group"></i> Bulk Certificates
                                </a>
                            </div>
                        </div>
                        
                        <div class="collapse p-4" id="excelUpload">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h5>📤 Upload Excel/CSV File</h5>
                                    <p class="text-muted">Format: Register No, Name, Department, Email, Status (present/absent/late)</p>
                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="event_id" value="<?= $event_id ?>">
                                        <div class="input-group">
                                            <input type="file" name="attendance_excel" class="form-control" accept=".csv,.xlsx" required>
                                            <button type="submit" class="btn btn-primary">Upload & Mark</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="event_id" value="<?= $event_id ?>">
                                <div class="table-responsive">
                                    <table class="table table-hover datatable">
                                        <thead>
                                            <tr>
                                                <th>Register No</th>
                                                <th>Name</th>
                                                <th>Department</th>
                                                <th>Current Status</th>
                                                <th>Mark Attendance</th>
                                                <th>Certificate</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while($student = $registered_students->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?= $student['reg_no'] ?></td>
                                                    <td><?= $student['name'] ?></td>
                                                    <td><?= $student['department'] ?></td>
                                                    <td>
                                                        <?php 
                                                        $status_class = '';
                                                        $status_icon = '';
                                                        switch($student['attendance_status']) {
                                                            case 'present':
                                                                $status_class = 'attendance-present';
                                                                $status_icon = '✅';
                                                                break;
                                                            case 'absent':
                                                                $status_class = 'attendance-absent';
                                                                $status_icon = '❌';
                                                                break;
                                                            case 'late':
                                                                $status_class = 'attendance-late';
                                                                $status_icon = '⏰';
                                                                break;
                                                            default:
                                                                $status_class = 'text-muted';
                                                                $status_icon = '⏳';
                                                        }
                                                        ?>
                                                        <span class="<?= $status_class ?>">
                                                            <?= $status_icon ?> <?= ucfirst($student['attendance_status'] ?? 'Not Marked') ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <select name="attendance[<?= $student['id'] ?>]" class="form-control form-control-sm" style="width: 150px;">
                                                            <option value="present" <?= $student['attendance_status'] == 'present' ? 'selected' : '' ?>>✅ Present</option>
                                                            <option value="absent" <?= $student['attendance_status'] == 'absent' ? 'selected' : '' ?>>❌ Absent</option>
                                                            <option value="late" <?= $student['attendance_status'] == 'late' ? 'selected' : '' ?>>⏰ Late</option>
                                                        </select>
                                                    </td>
                                                    <td>
                                                        <?php if($student['certificate_issued']): ?>
                                                            <span class="badge bg-success">Issued</span>
                                                        <?php else: ?>
                                                            <a href="index.php?generate_certificate=<?= $student['registration_id'] ?>" class="btn btn-sm btn-warning">
                                                                Generate
                                                            </a>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="mt-3">
                                    <button type="submit" name="mark_attendance" class="btn btn-primary btn-lg">
                                        <i class="fas fa-save"></i> Save Attendance
                                    </button>
                                    <a href="index.php?page=events" class="btn btn-secondary btn-lg">
                                        <i class="fas fa-arrow-left"></i> Back to Events
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 🎫 Bulk Certificates Generation Page - NEW -->
        <?php if($page == 'bulk_certificates' && isset($_GET['event_id']) && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $event_id = intval($_GET['event_id']);
            $event = $conn->query("SELECT * FROM events WHERE id = $event_id")->fetch_assoc();
            
            // Get students with their registration and attendance status
            $students = $conn->query("SELECT s.*, r.id as registration_id, r.attendance_status, 
                                             r.certificate_issued, r.certificate_no
                                      FROM students s
                                      JOIN registrations r ON s.id = r.student_id
                                      WHERE r.event_id = $event_id AND s.status = 'active'
                                      ORDER BY s.name");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-layer-group"></i> Bulk Certificate Generation - <?= $event['title'] ?></span>
                            <div>
                                <a href="index.php?bulk_download_certificates=1&event_id=<?= $event_id ?>" class="btn btn-success me-2">
                                    <i class="fas fa-download"></i> Download All as ZIP
                                </a>
                                <a href="index.php?page=events" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Back
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <form method="POST" id="bulkCertificateForm">
                                <input type="hidden" name="event_id" value="<?= $event_id ?>">
                                
                                <div class="select-all-container">
                                    <div class="row align-items-center">
                                        <div class="col-md-6">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="selectAll">
                                                <label class="form-check-label fw-bold" for="selectAll">
                                                    Select All Students
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 text-end">
                                            <button type="submit" name="generate_multiple_certificates" class="btn btn-primary" onclick="return confirm('Generate certificates for selected students?')">
                                                <i class="fas fa-certificate"></i> Generate Selected Certificates
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="table-responsive">
                                    <table class="table table-hover datatable">
                                        <thead>
                                            <tr>
                                                <th width="50">Select</th>
                                                <th>Register No</th>
                                                <th>Name</th>
                                                <th>Department</th>
                                                <th>Attendance Status</th>
                                                <th>Certificate Status</th>
                                                <th>Certificate No</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while($student = $students->fetch_assoc()): ?>
                                                <tr>
                                                    <td>
                                                        <input type="checkbox" name="selected_students[]" value="<?= $student['registration_id'] ?>" class="student-checkbox" 
                                                               <?= $student['certificate_issued'] ? 'disabled' : '' ?>>
                                                    </td>
                                                    <td><?= $student['reg_no'] ?></td>
                                                    <td><?= $student['name'] ?></td>
                                                    <td><?= $student['department'] ?></td>
                                                    <td>
                                                        <?php 
                                                        $attendance_class = '';
                                                        switch($student['attendance_status']) {
                                                            case 'present':
                                                                $attendance_class = 'attendance-present';
                                                                echo '<span class="' . $attendance_class . '">✅ Present</span>';
                                                                break;
                                                            case 'late':
                                                                $attendance_class = 'attendance-late';
                                                                echo '<span class="' . $attendance_class . '">⏰ Late</span>';
                                                                break;
                                                            case 'absent':
                                                                $attendance_class = 'attendance-absent';
                                                                echo '<span class="' . $attendance_class . '">❌ Absent</span>';
                                                                break;
                                                            default:
                                                                echo '<span class="text-muted">⏳ Not Marked</span>';
                                                        }
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <?php if($student['certificate_issued']): ?>
                                                            <span class="badge bg-success">Issued</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning">Not Issued</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?= $student['certificate_no'] ?? '—' ?>
                                                        <?php if($student['certificate_issued']): ?>
                                                            <a href="index.php?download_certificate=<?= $student['registration_id'] ?>" class="btn btn-sm btn-link">
                                                                <i class="fas fa-download"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <div class="mt-3 text-center">
                                    <button type="submit" name="generate_multiple_certificates" class="btn btn-primary btn-lg">
                                        <i class="fas fa-certificate"></i> Generate Certificates for Selected Students
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
            <script>
                // Select All functionality
                document.getElementById('selectAll').addEventListener('change', function() {
                    var checkboxes = document.querySelectorAll('.student-checkbox:not(:disabled)');
                    for (var checkbox of checkboxes) {
                        checkbox.checked = this.checked;
                    }
                });
            </script>
        <?php endif; ?>

        <!-- 🎫 Certificates Management -->
        <?php if($page == 'certificates' && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $certificates = $conn->query("SELECT c.*, e.title as event_title, s.name as student_name, s.reg_no,
                                         a.full_name as issued_by_name
                                         FROM certificates c
                                         JOIN events e ON c.event_id = e.id
                                         JOIN students s ON c.student_id = s.id
                                         LEFT JOIN admin a ON c.issued_by = a.id
                                         ORDER BY c.issue_date DESC LIMIT 50");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-certificate"></i> Certificate Management</span>
                            <div>
                                <select class="form-select form-select-sm" style="width: 200px; display: inline-block;" onchange="location = this.value;">
                                    <option value="">Select Event to Bulk Generate</option>
                                    <?php 
                                    $events_list = $conn->query("SELECT id, title FROM events WHERE event_date <= CURDATE() ORDER BY event_date DESC");
                                    while($ev = $events_list->fetch_assoc()) {
                                        echo "<option value='index.php?bulk_certificates&event_id={$ev['id']}'>📅 {$ev['title']}</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover datatable">
                                    <thead>
                                        <tr>
                                            <th>Certificate No</th>
                                            <th>Student</th>
                                            <th>Event</th>
                                            <th>Issue Date</th>
                                            <th>Issued By</th>
                                            <th>Verification</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($cert = $certificates->fetch_assoc()): ?>
                                            <tr>
                                                <td><strong><?= $cert['certificate_no'] ?></strong></td>
                                                <td>
                                                    <?= $cert['student_name'] ?><br>
                                                    <small><?= $cert['reg_no'] ?></small>
                                                </td>
                                                <td><?= $cert['event_title'] ?></td>
                                                <td><?= date('d M Y', strtotime($cert['issue_date'])) ?></td>
                                                <td><?= $cert['issued_by_name'] ?? 'System' ?></td>
                                                <td>
                                                    <span class="badge bg-info"><?= substr($cert['verification_code'], 0, 10) ?>...</span>
                                                </td>
                                                <td>
                                                    <a href="index.php?download_certificate=<?= $cert['id'] ?>" class="btn btn-sm btn-success">
                                                        <i class="fas fa-download"></i> Download
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 📈 Reports Section -->
        <?php if($page == 'reports' && isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): 
            $event_reports = $conn->query("SELECT e.id, e.title, e.event_date, e.max_participants,
                                          COUNT(DISTINCT r.id) as total_registrations,
                                          COUNT(DISTINCT a.id) as attendance_count,
                                          COUNT(DISTINCT c.id) as certificate_count
                                          FROM events e
                                          LEFT JOIN registrations r ON e.id = r.event_id AND r.status = 'approved'
                                          LEFT JOIN attendance a ON e.id = a.event_id
                                          LEFT JOIN certificates c ON e.id = c.event_id
                                          GROUP BY e.id
                                          ORDER BY e.event_date DESC");
        ?>
            <div class="row">
                <div class="col-12 mb-4">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-chart-bar"></i> Event Reports</span>
                            <a href="index.php?export_report=1&type=all" class="btn btn-success">
                                <i class="fas fa-file-excel"></i> Export All
                            </a>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover datatable">
                                    <thead>
                                        <tr>
                                            <th>Event</th>
                                            <th>Date</th>
                                            <th>Capacity</th>
                                            <th>Registrations</th>
                                            <th>Attendance</th>
                                            <th>Certificates</th>
                                            <th>Participation %</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($report = $event_reports->fetch_assoc()): ?>
                                            <tr>
                                                <td><strong><?= $report['title'] ?></strong></td>
                                                <td><?= date('d M Y', strtotime($report['event_date'])) ?></td>
                                                <td><?= $report['max_participants'] ?></td>
                                                <td><?= $report['total_registrations'] ?></td>
                                                <td><?= $report['attendance_count'] ?></td>
                                                <td><?= $report['certificate_count'] ?></td>
                                                <td>
                                                    <?php 
                                                        $percentage = $report['total_registrations'] > 0 
                                                            ? round(($report['attendance_count'] / $report['total_registrations']) * 100, 2) 
                                                            : 0;
                                                    ?>
                                                    <div class="progress" style="height: 20px;">
                                                        <div class="progress-bar" style="width: <?= $percentage ?>%">
                                                            <?= $percentage ?>%
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <a href="index.php?export_report=1&type=event&id=<?= $report['id'] ?>" class="btn btn-sm btn-success">
                                                        <i class="fas fa-file-excel"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-trophy"></i> Top Participants
                        </div>
                        <div class="card-body">
                            <?php 
                            $top_students = $conn->query("SELECT s.name, s.reg_no, s.department, 
                                                         COUNT(DISTINCT r.event_id) as events_count,
                                                         COUNT(DISTINCT a.id) as attendance_count,
                                                         COUNT(DISTINCT c.id) as certificate_count
                                                         FROM students s
                                                         LEFT JOIN registrations r ON s.id = r.student_id
                                                         LEFT JOIN attendance a ON s.id = a.student_id
                                                         LEFT JOIN certificates c ON s.id = c.student_id
                                                         WHERE s.status = 'active'
                                                         GROUP BY s.id
                                                         ORDER BY events_count DESC
                                                         LIMIT 10");
                            ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Rank</th>
                                            <th>Register No</th>
                                            <th>Name</th>
                                            <th>Department</th>
                                            <th>Events</th>
                                            <th>Attendance</th>
                                            <th>Certificates</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $rank = 1;
                                        while($student = $top_students->fetch_assoc()): 
                                        ?>
                                            <tr>
                                                <td>
                                                    <?php if($rank == 1): ?>
                                                        🥇 Gold
                                                    <?php elseif($rank == 2): ?>
                                                        🥈 Silver
                                                    <?php elseif($rank == 3): ?>
                                                        🥉 Bronze
                                                    <?php else: ?>
                                                        #<?= $rank ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= $student['reg_no'] ?></td>
                                                <td><?= $student['name'] ?></td>
                                                <td><?= $student['department'] ?></td>
                                                <td><span class="event-badge"><?= $student['events_count'] ?></span></td>
                                                <td><span class="badge bg-info"><?= $student['attendance_count'] ?></span></td>
                                                <td><span class="badge bg-warning"><?= $student['certificate_count'] ?></span></td>
                                            </tr>
                                        <?php 
                                        $rank++;
                                        endwhile; 
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-chart-pie"></i> Department Statistics
                        </div>
                        <div class="card-body">
                            <?php 
                            $dept_stats = $conn->query("SELECT department, COUNT(*) as student_count,
                                                       SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count
                                                       FROM students 
                                                       GROUP BY department
                                                       ORDER BY student_count DESC");
                            ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Department</th>
                                            <th>Total Students</th>
                                            <th>Active</th>
                                            <th>Pending</th>
                                            <th>Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($dept = $dept_stats->fetch_assoc()): 
                                            $pending = $dept['student_count'] - $dept['active_count'];
                                            $rate = $dept['student_count'] > 0 ? round(($dept['active_count'] / $dept['student_count']) * 100) : 0;
                                        ?>
                                            <tr>
                                                <td><?= $dept['department'] ?></td>
                                                <td><?= $dept['student_count'] ?></td>
                                                <td><?= $dept['active_count'] ?></td>
                                                <td><?= $pending ?></td>
                                                <td>
                                                    <div class="progress">
                                                        <div class="progress-bar" style="width: <?= $rate ?>%">
                                                            <?= $rate ?>%
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 📝 Available Events for Students -->
        <?php if($page == 'available_events' && isset($_SESSION['role']) && $_SESSION['role'] == 'student'): 
            $available = $conn->query("SELECT e.*, 
                                       (SELECT COUNT(*) FROM registrations WHERE event_id = e.id) as registered,
                                       (SELECT COUNT(*) FROM registrations WHERE event_id = e.id AND student_id = {$_SESSION['user_id']}) as is_registered
                                       FROM events e 
                                       WHERE e.event_date >= CURDATE() 
                                       ORDER BY e.event_date ASC");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-calendar-alt"></i> Available Events
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <?php if($available->num_rows > 0): ?>
                                    <?php while($event = $available->fetch_assoc()): ?>
                                        <div class="col-md-4 mb-4">
                                            <div class="card h-100 hover-scale">
                                                <div class="card-body">
                                                    <h5 class="card-title"><?= $event['title'] ?></h5>
                                                    <p class="card-text"><?= substr($event['description'], 0, 100) ?>...</p>
                                                    <div class="mb-2">
                                                        <small class="d-block"><i class="fas fa-calendar"></i> <?= date('d M Y', strtotime($event['event_date'])) ?></small>
                                                        <small class="d-block"><i class="fas fa-map-marker-alt"></i> <?= $event['venue'] ?></small>
                                                        <small class="d-block"><i class="fas fa-users"></i> <?= $event['registered'] ?>/<?= $event['max_participants'] ?> Registered</small>
                                                    </div>
                                                    <?php if($event['is_registered'] > 0): ?>
                                                        <button class="btn btn-success w-100" disabled>✅ Already Registered</button>
                                                    <?php elseif($event['registered'] >= $event['max_participants']): ?>
                                                        <button class="btn btn-secondary w-100" disabled>❌ Full</button>
                                                    <?php else: ?>
                                                        <a href="index.php?register_event=<?= $event['id'] ?>" class="btn btn-primary w-100">📝 Register Now</a>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <div class="col-12 text-center py-5">
                                        <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                                        <h4>No Events Available</h4>
                                        <p class="text-muted">Check back later for new events!</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 📋 My Registrations & Certificates -->
        <?php if($page == 'my_registrations' && isset($_SESSION['role']) && $_SESSION['role'] == 'student'): 
            $my_events = $conn->query("SELECT e.*, r.registration_date, r.attendance_status, 
                                      r.certificate_issued, r.certificate_no
                                      FROM events e 
                                      JOIN registrations r ON e.id = r.event_id 
                                      WHERE r.student_id = {$_SESSION['user_id']} 
                                      ORDER BY e.event_date DESC");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-clipboard-list"></i> My Registered Events
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover datatable">
                                    <thead>
                                        <tr>
                                            <th>Event Name</th>
                                            <th>Date</th>
                                            <th>Venue</th>
                                            <th>Attendance</th>
                                            <th>Certificate</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if($my_events->num_rows > 0): ?>
                                            <?php while($event = $my_events->fetch_assoc()): ?>
                                                <tr>
                                                    <td><strong><?= $event['title'] ?></strong></td>
                                                    <td><?= date('d M Y', strtotime($event['event_date'])) ?></td>
                                                    <td><?= $event['venue'] ?></td>
                                                    <td>
                                                        <?php 
                                                        $att_class = '';
                                                        switch($event['attendance_status']) {
                                                            case 'present':
                                                                $att_class = 'attendance-present';
                                                                echo '<span class="' . $att_class . '">✅ Present</span>';
                                                                break;
                                                            case 'absent':
                                                                $att_class = 'attendance-absent';
                                                                echo '<span class="' . $att_class . '">❌ Absent</span>';
                                                                break;
                                                            case 'late':
                                                                $att_class = 'attendance-late';
                                                                echo '<span class="' . $att_class . '">⏰ Late</span>';
                                                                break;
                                                            default:
                                                                echo '<span class="text-muted">⏳ Not Marked</span>';
                                                        }
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <?php if($event['certificate_issued']): ?>
                                                            <?php 
                                                            $cert = $conn->query("SELECT id FROM certificates 
                                                                                WHERE event_id = {$event['id']} 
                                                                                AND student_id = {$_SESSION['user_id']}")->fetch_assoc();
                                                            ?>
                                                            <a href="index.php?download_certificate=<?= $cert['id'] ?>" class="btn btn-sm btn-success">
                                                                <i class="fas fa-download"></i> Download
                                                            </a>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary">Not Issued</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if($event['event_date'] > date('Y-m-d')): ?>
                                                            <span class="badge bg-success">Upcoming</span>
                                                        <?php elseif($event['event_date'] == date('Y-m-d')): ?>
                                                            <span class="badge bg-warning">Today</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary">Completed</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-5">
                                                    <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                                    <p>You haven't registered for any events yet!</p>
                                                    <a href="index.php?page=available_events" class="btn btn-primary">Browse Events</a>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- 🎫 My Certificates -->
        <?php if($page == 'my_certificates' && isset($_SESSION['role']) && $_SESSION['role'] == 'student'): 
            $my_certs = $conn->query("SELECT c.*, e.title as event_title, e.event_date
                                     FROM certificates c
                                     JOIN events e ON c.event_id = e.id
                                     WHERE c.student_id = {$_SESSION['user_id']}
                                     ORDER BY c.issue_date DESC");
        ?>
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-certificate"></i> My Certificates
                        </div>
                        <div class="card-body">
                            <?php if($my_certs->num_rows > 0): ?>
                                <div class="row">
                                    <?php while($cert = $my_certs->fetch_assoc()): ?>
                                        <div class="col-md-6 mb-4">
                                            <div class="card certificate-preview">
                                                <div class="card-body">
                                                    <h4 class="gradient-text">Certificate of Participation</h4>
                                                    <h5><?= $cert['event_title'] ?></h5>
                                                    <p>Certificate No: <?= $cert['certificate_no'] ?></p>
                                                    <p>Issued on: <?= date('d F Y', strtotime($cert['issue_date'])) ?></p>
                                                    <a href="index.php?download_certificate=<?= $cert['id'] ?>" class="btn btn-success">
                                                        <i class="fas fa-download"></i> Download Certificate
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-certificate fa-4x text-muted mb-3"></i>
                                    <h4>No Certificates Yet</h4>
                                    <p class="text-muted">Participate in events to earn certificates!</p>
                                    <a href="index.php?page=available_events" class="btn btn-primary">Browse Events</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- 📌 Footer -->
    <div class="footer mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-4">
                    <h5>🎓 EventMaster</h5>
                    <p class="text-muted">Complete College Event Management Solution</p>
                </div>
                <div class="col-md-4">
                    <h5>Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="index.php" class="text-muted">Home</a></li>
                        <li><a href="index.php?page=login" class="text-muted">Login</a></li>
                        <li><a href="index.php?page=register" class="text-muted">Register</a></li>
                    </ul>
                </div>
                <div class="col-md-4">
                    <h5>Contact</h5>
                    <p class="text-muted">
                        <i class="fas fa-envelope"></i> support@eventmaster.edu<br>
                        <i class="fas fa-phone"></i> +91 9876543210
                    </p>
                </div>
            </div>
            <hr>
            <p class="mb-0">🎓 College Event Management System | Developed by Thiru Project | © 2024</p>
            <p class="text-muted mt-2">
                <i class="fas fa-database"></i> MySQL | 
                <i class="fas fa-code"></i> PHP | 
                <i class="fas fa-paint-brush"></i> Bootstrap | 
                <i class="fas fa-certificate"></i> Certificate Ready
            </p>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('.datatable').DataTable({
                pageLength: 10,
                responsive: true,
                language: {
                    search: "🔍 Search:",
                    lengthMenu: "Show _MENU_ entries",
                    info: "Showing _START_ to _END_ of _TOTAL_ entries",
                    paginate: {
                        first: "⏮️",
                        last: "⏭️",
                        next: "➡️",
                        previous: "⬅️"
                    }
                }
            });
        });
        
        // Auto hide alerts after 5 seconds
        setTimeout(function() {
            $('.alert').fadeOut('slow');
        }, 5000);
        
        // Confirmation for delete actions
        function confirmDelete(message) {
            return confirm(message || 'Are you sure?');
        }
        
        // Live search for tables
        function liveSearch(input, tableId) {
            var filter = input.value.toUpperCase();
            var table = document.getElementById(tableId);
            var tr = table.getElementsByTagName("tr");
            
            for (var i = 0; i < tr.length; i++) {
                var td = tr[i].getElementsByTagName("td")[1];
                if (td) {
                    var txtValue = td.textContent || td.innerText;
                    if (txtValue.toUpperCase().indexOf(filter) > -1) {
                        tr[i].style.display = "";
                    } else {
                        tr[i].style.display = "none";
                    }
                }
            }
        }
        
        // Print certificate
        function printCertificate(certId) {
            var printWindow = window.open('index.php?download_certificate=' + certId + '&print=1', '_blank');
            printWindow.print();
        }
    </script>
</body>
</html>