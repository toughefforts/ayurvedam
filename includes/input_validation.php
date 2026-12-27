<?php
/**
 * Input Validation and Security Functions
 * 
 * This file contains validation functions for patient management system
 * to ensure data integrity and prevent security issues.
 */

/**
 * Debug Input Validation
 * 
 * Validates and logs input validation attempts
 */
function debugInputValidation($input, $type) {
    $result = false;
    $message = '';
    
    switch($type) {
        case 'email':
            $result = filter_var($input, FILTER_VALIDATE_EMAIL) !== false;
            $message = $result ? 'Valid email format' : 'Invalid email format';
            break;
            
        case 'phone':
            $result = preg_match('/^[0-9]{10}$/', $input);
            $message = $result ? 'Valid 10-digit phone' : 'Invalid phone format';
            break;
            
        case 'name':
            $result = preg_match('/^[a-zA-Z\s]{2,50}$/', $input);
            $message = $result ? 'Valid name format' : 'Invalid name format';
            break;
            
        case 'ayur_id':
            $result = preg_match('/^[A-Z0-9]{4,20}$/', $input);
            $message = $result ? 'Valid Ayur ID format' : 'Invalid Ayur ID format';
            break;
            
        case 'pincode':
            $result = preg_match('/^[0-9]{6}$/', $input);
            $message = $result ? 'Valid 6-digit pincode' : 'Invalid pincode format';
            break;
            
        default:
            $result = !empty($input);
            $message = $result ? 'Input not empty' : 'Input is empty';
    }
    
    // Log validation attempt if debug mode is on
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        logError("Input Validation Debug", [
            // Keep diagnostics useful without copying patient data into logs.
            'input_length' => is_scalar($input) ? strlen((string) $input) : null,
            'type' => $type,
            'result' => $result,
            'message' => $message,
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
    }
    
    return $result;
}

/**
 * SQL Injection Check
 * 
 * Checks for potential SQL injection attempts
 */
function debugSQLInjection($input) {
    $dangerous_patterns = [
        'DROP', 'DELETE', 'INSERT', 'UPDATE', 'UNION', 'SELECT', 
        '--', ';', '/*', '*/', 'xp_', 'sp_', 'EXEC', 'ALTER'
    ];
    
    foreach ($dangerous_patterns as $pattern) {
        if (stripos($input, $pattern) !== false) {
            logError("Potential SQL injection detected", [
                'pattern_matched' => $pattern,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
            ]);
            return true;
        }
    }
    
    return false;
}

/**
 * XSS Protection
 * 
 * Sanitizes input to prevent XSS attacks
 */
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate Patient Data
 * 
 * Comprehensive validation for patient form data
 */
function validatePatientData($data) {
    $errors = [];
    
    // Required fields validation
    $required_fields = ['ayur_id', 'name', 'email', 'phone'];
    foreach ($required_fields as $field) {
        if (empty($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
        }
    }
    
    // Email validation
    if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address';
    }
    
    // Phone validation
    if (!empty($data['phone']) && !preg_match('/^[0-9]{10}$/', $data['phone'])) {
        $errors['phone'] = 'Please enter a valid 10-digit phone number';
    }
    
    // Ayur ID validation
    if (!empty($data['ayur_id']) && !preg_match('/^[A-Z0-9]{4,20}$/', $data['ayur_id'])) {
        $errors['ayur_id'] = 'Ayur ID must be 4-20 alphanumeric characters';
    }
    
    // Pincode validation
    if (!empty($data['pincode']) && !preg_match('/^[0-9]{6}$/', $data['pincode'])) {
        $errors['pincode'] = 'Please enter a valid 6-digit pincode';
    }
    
    // Check for SQL injection attempts
    foreach ($data as $key => $value) {
        if (is_string($value) && debugSQLInjection($value)) {
            $errors[$key] = 'Invalid characters detected';
        }
    }
    
    return $errors;
}

/**
 * CSRF Token Validation
 * 
 * Validates CSRF token for form submissions
 */
function validateCSRFToken($token) {
    if (empty($_SESSION['admin_csrf'])) {
        logError("CSRF token not set in session", [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
        return false;
    }
    
    if (empty($token)) {
        logError("CSRF token not provided in request", [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
        return false;
    }
    
    if (!hash_equals($_SESSION['admin_csrf'], $token)) {
        logError("CSRF token mismatch", [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
        return false;
    }
    
    return true;
}

/**
 * File Upload Validation
 * 
 * Validates uploaded files for security
 */
function validateFileUpload($file, $allowed_types = ['jpg', 'jpeg', 'png', 'pdf']) {
    $errors = [];
    
    // Check if file was uploaded
    if (!is_array($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['No file uploaded'];
    }
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload error: ' . $file['error'];
        return $errors;
    }
    
    // Check file size (5MB limit)
    $max_size = 5 * 1024 * 1024; // 5MB in bytes
    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > $max_size) {
        $errors[] = 'File size exceeds 5MB limit';
    }
    
    // Check file type
    $file_extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($file_extension, $allowed_types)) {
        $errors[] = 'Invalid file type. Allowed: ' . implode(', ', $allowed_types);
    }

    if (empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
        $errors[] = 'Invalid uploaded file';
        return $errors;
    }
    
    // Require the actual MIME type to match the permitted extension.
    $allowed_mimes_by_extension = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'pdf' => ['application/pdf', 'application/x-pdf'],
    ];
    
    if (function_exists('finfo_file')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = $finfo ? finfo_file($finfo, (string) $file['tmp_name']) : false;
        if ($finfo) {
            finfo_close($finfo);
        }
        
        if (!in_array($mime_type, $allowed_mimes_by_extension[$file_extension] ?? [], true)) {
            $errors[] = 'Invalid file MIME type';
        }
    } else {
        $errors[] = 'File type validation is unavailable';
    }
    
    return $errors;
}
?>
