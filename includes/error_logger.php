<?php
/**
 * Custom Error Logger for Patient Management System
 * 
 * This function logs errors with detailed context information
 * for debugging and monitoring purposes.
 */

function logError($message, $context = []) {
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'message' => $message,
        'context' => $context,
        'user' => $_SESSION['admin_username'] ?? 'unknown',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
    ];
    
    // Create logs directory if it doesn't exist
    $log_dir = __DIR__ . '/../logs';
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    // Write to log file
    $log_file = $log_dir . '/patient_management.log';
    file_put_contents($log_file, json_encode($log_entry) . "\n", FILE_APPEND);
}

/**
 * Performance Monitor
 * 
 * Monitors script execution time and logs slow operations
 */
function monitorPerformance($start_time, $operation_name = 'Script') {
    $end_time = microtime(true);
    $execution_time = $end_time - $start_time;
    
    if ($execution_time > 2.0) { // Log slow operations
        logError("Slow operation detected", [
            'operation' => $operation_name,
            'execution_time' => $execution_time,
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
    }
    
    return $execution_time;
}

/**
 * Debug Query Logger
 * 
 * Logs SQL queries for debugging purposes
 */
function debug_query($sql, $params = []) {
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        logError("SQL Query Debug", [
            'query' => $sql,
            'parameters' => $params,
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
    }
}

/**
 * Custom Error Handler
 * 
 * Provides better error handling and logging
 */
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    $error_msg = "Error [$errno]: $errstr in $errfile on line $errline";
    
    logError("PHP Error", [
        'error_message' => $error_msg,
        'error_number' => $errno,
        'file' => $errfile,
        'line' => $errline
    ]);
    
    if (ini_get('display_errors')) {
        echo "<div class='alert alert-danger' style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; margin: 10px 0; border-radius: 8px;'>";
        echo "<strong>Error:</strong> " . htmlspecialchars($error_msg);
        echo "</div>";
    }
    
    return true;
}

// Set custom error handler if in debug mode
if (defined('DEBUG_MODE') && DEBUG_MODE) {
    set_error_handler('customErrorHandler');
}
?>
