<?php
/**
 * Performance Monitoring and Debugging Utilities
 * 
 * This file contains utilities for monitoring system performance
 * and providing debugging capabilities for the patient management system.
 */

/**
 * Performance Monitor Class
 */
class PerformanceMonitor {
    private static $start_time;
    private static $checkpoints = [];
    
    /**
     * Start monitoring
     */
    public static function start() {
        self::$start_time = microtime(true);
        self::$checkpoints = [];
    }
    
    /**
     * Add a checkpoint
     */
    public static function checkpoint($name) {
        if (self::$start_time) {
            $current_time = microtime(true);
            $elapsed = $current_time - self::$start_time;
            self::$checkpoints[$name] = $elapsed;
            
            // Log slow checkpoints
            if ($elapsed > 1.0) {
                logError("Slow checkpoint detected", [
                    'checkpoint' => $name,
                    'elapsed_time' => $elapsed,
                    'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
                ]);
            }
        }
    }
    
    /**
     * Get total execution time
     */
    public static function getTotalTime() {
        if (self::$start_time) {
            return microtime(true) - self::$start_time;
        }
        return 0;
    }
    
    /**
     * Get all checkpoints
     */
    public static function getCheckpoints() {
        return self::$checkpoints;
    }
    
    /**
     * End monitoring and log results
     */
    public static function end($operation_name = 'Script') {
        $total_time = self::getTotalTime();
        
        if ($total_time > 2.0) {
            logError("Slow operation completed", [
                'operation' => $operation_name,
                'total_time' => $total_time,
                'checkpoints' => self::$checkpoints,
                'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
            ]);
        }
        
        return $total_time;
    }
}

/**
 * Database Query Logger
 */
class QueryLogger {
    private static $queries = [];
    private static $slow_queries = [];
    
    /**
     * Log a query
     */
    public static function log($sql, $params = [], $execution_time = 0) {
        $query_info = [
            'sql' => $sql,
            'params' => $params,
            'execution_time' => $execution_time,
            'timestamp' => microtime(true),
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ];
        
        self::$queries[] = $query_info;
        
        // Log slow queries (over 1 second)
        if ($execution_time > 1.0) {
            self::$slow_queries[] = $query_info;
            logError("Slow database query detected", $query_info);
        }
        
        // Debug logging if enabled
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_query($sql, $params);
        }
    }
    
    /**
     * Get all queries
     */
    public static function getQueries() {
        return self::$queries;
    }
    
    /**
     * Get slow queries
     */
    public static function getSlowQueries() {
        return self::$slow_queries;
    }
    
    /**
     * Get query statistics
     */
    public static function getStats() {
        $total_queries = count(self::$queries);
        $total_time = array_sum(array_column(self::$queries, 'execution_time'));
        $avg_time = $total_queries > 0 ? $total_time / $total_queries : 0;
        $slow_count = count(self::$slow_queries);
        
        return [
            'total_queries' => $total_queries,
            'total_time' => $total_time,
            'average_time' => $avg_time,
            'slow_queries' => $slow_count,
            'slow_percentage' => $total_queries > 0 ? ($slow_count / $total_queries) * 100 : 0
        ];
    }
}

/**
 * System Health Checker
 */
class SystemHealth {
    
    /**
     * Check database connection
     */
    public static function checkDatabase($conn) {
        $result = [
            'status' => 'unknown',
            'message' => '',
            'details' => []
        ];
        
        try {
            if ($conn->connect_error) {
                $result['status'] = 'error';
                $result['message'] = 'Database connection failed';
                $result['details']['error'] = $conn->connect_error;
            } else {
                $result['status'] = 'ok';
                $result['message'] = 'Database connection successful';
                $result['details']['server_info'] = $conn->server_info;
                $result['details']['host_info'] = $conn->host_info;
                
                // Check patient table
                $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'patients'");
                if ($table_check && mysqli_num_rows($table_check) > 0) {
                    $result['details']['patients_table'] = 'exists';
                    
                    // Get patient count
                    $count_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM patients");
                    if ($count_result) {
                        $count = mysqli_fetch_assoc($count_result)['count'];
                        $result['details']['patient_count'] = $count;
                    }
                } else {
                    $result['details']['patients_table'] = 'missing';
                }
            }
        } catch (Exception $e) {
            $result['status'] = 'error';
            $result['message'] = 'Database check failed: ' . $e->getMessage();
        }
        
        return $result;
    }
    
    /**
     * Check file upload directory
     */
    public static function checkUploadDirectory() {
        $result = [
            'status' => 'unknown',
            'message' => '',
            'details' => []
        ];
        
        $upload_dir = __DIR__ . '/../uploads/identity_proofs';
        
        if (!is_dir($upload_dir)) {
            if (mkdir($upload_dir, 0755, true)) {
                $result['status'] = 'ok';
                $result['message'] = 'Upload directory created';
                $result['details']['created'] = true;
            } else {
                $result['status'] = 'error';
                $result['message'] = 'Failed to create upload directory';
            }
        } else {
            $result['status'] = 'ok';
            $result['message'] = 'Upload directory exists';
            $result['details']['writable'] = is_writable($upload_dir);
            $result['details']['path'] = $upload_dir;
        }
        
        // Check .htaccess protection
        $htaccess_file = $upload_dir . '/.htaccess';
        if (!file_exists($htaccess_file)) {
            $htaccess_content = "Order deny,allow\nDeny from all";
            if (file_put_contents($htaccess_file, $htaccess_content)) {
                $result['details']['htaccess_created'] = true;
            }
        } else {
            $result['details']['htaccess_exists'] = true;
        }
        
        return $result;
    }
    
    /**
     * Check memory usage
     */
    public static function checkMemoryUsage() {
        $result = [
            'status' => 'ok',
            'message' => '',
            'details' => []
        ];
        
        $memory_usage = memory_get_usage(true);
        $memory_limit = ini_get('memory_limit');
        
        $result['details']['current_usage'] = $memory_usage;
        $result['details']['memory_limit'] = $memory_limit;
        $result['details']['usage_percentage'] = self::getMemoryUsagePercentage();
        
        if ($result['details']['usage_percentage'] > 80) {
            $result['status'] = 'warning';
            $result['message'] = 'High memory usage detected';
        }
        
        return $result;
    }
    
    /**
     * Get memory usage percentage
     */
    private static function getMemoryUsagePercentage() {
        $memory_usage = memory_get_usage(true);
        $memory_limit = ini_get('memory_limit');
        
        // Convert memory limit to bytes
        if (preg_match('/^(\d+)(.)$/', $memory_limit, $matches)) {
            $unit = strtolower($matches[2]);
            $value = (int) $matches[1];
            
            switch ($unit) {
                case 'g': $value *= 1024;
                case 'm': $value *= 1024;
                case 'k': $value *= 1024;
            }
            
            return ($memory_usage / $value) * 100;
        }
        
        return 0;
    }
    
    /**
     * Generate system health report
     */
    public static function generateReport($conn = null) {
        $report = [
            'timestamp' => date('Y-m-d H:i:s'),
            'checks' => []
        ];
        
        // Database check
        if ($conn) {
            $report['checks']['database'] = self::checkDatabase($conn);
        }
        
        // Upload directory check
        $report['checks']['upload_directory'] = self::checkUploadDirectory();
        
        // Memory usage check
        $report['checks']['memory_usage'] = self::checkMemoryUsage();
        
        // Performance stats
        $report['checks']['performance'] = QueryLogger::getStats();
        
        // Overall status
        $error_count = 0;
        $warning_count = 0;
        
        foreach ($report['checks'] as $check) {
            if (isset($check['status'])) {
                if ($check['status'] === 'error') $error_count++;
                elseif ($check['status'] === 'warning') $warning_count++;
            }
        }
        
        if ($error_count > 0) {
            $report['overall_status'] = 'error';
        } elseif ($warning_count > 0) {
            $report['overall_status'] = 'warning';
        } else {
            $report['overall_status'] = 'ok';
        }
        
        return $report;
    }
}

/**
 * Debug Helper Functions
 */

/**
 * Debug POST data
 */
function debugPostData() {
    if (defined('DEBUG_MODE') && DEBUG_MODE && !empty($_POST)) {
        logError("POST Data Debug", [
            'post_data' => $_POST,
            'files_data' => $_FILES ?? [],
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
    }
}

/**
 * Debug session data
 */
function debugSessionData() {
    if (defined('DEBUG_MODE') && DEBUG_MODE && !empty($_SESSION)) {
        $safe_session = $_SESSION;
        // Remove sensitive data
        unset($safe_session['admin_csrf']);
        unset($safe_session['admin_password']);
        
        logError("Session Data Debug", [
            'session_data' => $safe_session,
            'script' => $_SERVER['PHP_SELF'] ?? 'unknown'
        ]);
    }
}

/**
 * Debug file upload
 */
function debugFileUpload($file) {
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        $debug_info = [
            'name' => $file['name'] ?? 'unknown',
            'type' => $file['type'] ?? 'unknown',
            'size' => $file['size'] ?? 0,
            'tmp_name' => $file['tmp_name'] ?? 'unknown',
            'error' => $file['error'] ?? 'unknown',
            'is_uploaded' => is_uploaded_file($file['tmp_name'] ?? '') ? 'yes' : 'no'
        ];
        
        logError("File Upload Debug", $debug_info);
    }
}
?>
