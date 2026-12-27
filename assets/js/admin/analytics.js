/**
 * ==========================================================
 * ADMIN ANALYTICS JAVASCRIPT
 * Handles admin analytics data fetching and visualization
 * ==========================================================
 */

/**
 * Initialize analytics functionality
 */
document.addEventListener('DOMContentLoaded', function() {
    initializeAnalytics();
});

/**
 * Initialize analytics module
 */
function initializeAnalytics() {
    // Load analytics data if container exists
    const container = document.querySelector('#analytics-container');
    if (container && container.classList.contains('analytics-container')) {
        loadAnalyticsData();
    }
    
    // Initialize refresh functionality
    initializeRefreshButton();
    
    // Initialize date range filters if present
    initializeDateFilters();
}

/**
 * Load analytics data from server
 * @param {Object} options - Loading options
 * @param {string} options.startDate - Start date for filtering
 * @param {string} options.endDate - End date for filtering
 */
async function loadAnalyticsData(options = {}) {
    const container = document.querySelector('#analytics-container, .analytics-container');
    if (!container) return;
    
    // Show loading state
    showLoadingState(container);
    
    try {
        // Build query parameters
        const params = new URLSearchParams();
        
        if (options.startDate) {
            params.append('start_date', options.startDate);
        }
        
        if (options.endDate) {
            params.append('end_date', options.endDate);
        }
        
        // Add CSRF token if available
        const csrfToken = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (csrfToken) {
            params.append('csrf_token', csrfToken);
        }
        
        const response = await fetch(`admin/analytics.php?${params.toString()}`, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: params.toString()
        });
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        const data = await response.json();
        
        if (data.status === 'success') {
            container.innerHTML = renderAnalyticsContent(data.data);
            initializeAnalyticsInteractivity();
        } else {
            showErrorState(container, new Error(data.message || 'Failed to load analytics'));
        }
    } catch (error) {
        console.error('Error loading analytics:', error);
        showErrorState(container, error);
    }
}

/**
 * Render analytics content HTML
 * @param {Object} analytics - Analytics data
 * @returns {string} - HTML content
 */
function renderAnalyticsContent(analytics) {
    if (!analytics) {
        return `
            <div class="error-state">
                <div class="error-state-icon">
                    <i class="fa-solid fa-exclamation-triangle"></i>
                </div>
                <h4>No Analytics Data</h4>
                <p>Unable to load analytics information.</p>
            </div>
        `;
    }
    
    return `
        <div class="analytics-dashboard">
            <div class="analytics-header">
                <h3><i class="fa-solid fa-chart-line"></i> Admin Analytics Dashboard</h3>
                <div class="analytics-actions">
                    <button class="admin-btn secondary" onclick="refreshAnalytics()">
                        <i class="fa-solid fa-refresh"></i> Refresh
                    </button>
                    <button class="admin-btn primary" onclick="exportAnalytics()">
                        <i class="fa-solid fa-download"></i> Export
                    </button>
                </div>
            </div>
            
            <div class="analytics-grid">
                <div class="analytics-card total">
                    <div class="analytics-icon">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.total_records || 0}</h3>
                        <p>Total Records</p>
                        <div class="analytics-trend">
                            <span class="trend-period">This Month: ${analytics.records_this_month || 0}</span>
                        </div>
                    </div>
                </div>
                
                <div class="analytics-card approved">
                    <div class="analytics-icon">
                        <i class="fa-solid fa-user-check"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.approved_records || 0}</h3>
                        <p>Approved</p>
                        <div class="analytics-percentage">
                            ${analytics.approval_percentage?.approved || 0}%
                        </div>
                    </div>
                </div>
                
                <div class="analytics-card pending">
                    <div class="analytics-icon">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.pending_records || 0}</h3>
                        <p>Pending</p>
                        <div class="analytics-percentage">
                            ${analytics.approval_percentage?.pending || 0}%
                        </div>
                    </div>
                </div>
                
                <div class="analytics-card rejected">
                    <div class="analytics-icon">
                        <i class="fa-solid fa-user-times"></i>
                    </div>
                    <div class="analytics-info">
                        <h3>${analytics.rejected_records || 0}</h3>
                        <p>Rejected</p>
                        <div class="analytics-percentage">
                            ${analytics.approval_percentage?.rejected || 0}%
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="analytics-charts">
                <div class="chart-container">
                    <div class="chart-header">
                        <h4><i class="fa-solid fa-chart-bar"></i> Monthly Registration Trends</h4>
                    </div>
                    <div class="chart-content">
                        ${renderMonthlyTrendsChart(analytics.monthly_trends || [])}
                    </div>
                </div>
                
                <div class="chart-container">
                    <div class="chart-header">
                        <h4><i class="fa-solid fa-chart-pie"></i> Gender Distribution</h4>
                    </div>
                    <div class="chart-content">
                        ${renderGenderDistributionChart(analytics.gender_distribution || [])}
                    </div>
                </div>
            </div>
            
            <div class="analytics-charts">
                <div class="chart-container">
                    <div class="chart-header">
                        <h4><i class="fa-solid fa-chart-pie"></i> Blood Group Distribution</h4>
                    </div>
                    <div class="chart-content">
                        ${renderBloodGroupDistributionChart(analytics.blood_group_distribution || [])}
                    </div>
                </div>
                
                <div class="chart-container">
                    <div class="chart-header">
                        <h4><i class="fa-solid fa-chart-bar"></i> Age Distribution</h4>
                    </div>
                    <div class="chart-content">
                        ${renderAgeDistributionChart(analytics.age_distribution || [])}
                    </div>
                </div>
            </div>
            
            <div class="analytics-details">
                <div class="detail-section">
                    <h4><i class="fa-solid fa-clock"></i> Recent Activity</h4>
                    <div class="recent-records">
                        ${renderRecentRecords(analytics.recent_records || [])}
                    </div>
                </div>
                
                <div class="detail-section">
                    <h4><i class="fa-solid fa-history"></i> Activity Logs</h4>
                    <div class="activity-logs">
                        ${renderActivityLogs(analytics.activity_logs || [])}
                    </div>
                </div>
            </div>
        </div>
    `;
}

/**
 * Render monthly trends chart
 * @param {Array} trends - Monthly trend data
 * @returns {string} - Chart HTML
 */
function renderMonthlyTrendsChart(trends) {
    if (!trends.length) {
        return '<p class="no-data">No data available</p>';
    }
    
    const maxCount = Math.max(...trends.map(t => t.count));
    
    return `
        <div class="bar-chart">
            <div class="chart-bars">
                ${trends.map(trend => `
                    <div class="bar-wrapper">
                        <div class="bar" style="height: ${(trend.count / maxCount) * 100}%">
                            <span class="bar-value">${trend.count}</span>
                        </div>
                        <span class="bar-label">${formatMonth(trend.month)}</span>
                    </div>
                `).join('')}
            </div>
        </div>
    `;
}

/**
 * Render gender distribution chart
 * @param {Array} genderData - Gender distribution data
 * @returns {string} - Chart HTML
 */
function renderGenderDistributionChart(genderData) {
    if (!genderData.length) {
        return '<p class="no-data">No data available</p>';
    }
    
    const total = genderData.reduce((sum, item) => sum + item.count, 0);
    
    return `
        <div class="pie-chart-summary">
            ${genderData.map(item => `
                <div class="chart-item">
                    <div class="chart-label">
                        <span class="color-dot" style="background: ${getGenderColor(item.gender)}"></span>
                        <span>${item.gender}</span>
                    </div>
                    <div class="chart-value">
                        <strong>${item.count}</strong>
                        <small>(${total > 0 ? ((item.count / total) * 100).toFixed(1) : 0}%)</small>
                    </div>
                </div>
            `).join('')}
        </div>
    `;
}

/**
 * Render blood group distribution chart
 * @param {Array} bloodData - Blood group distribution data
 * @returns {string} - Chart HTML
 */
function renderBloodGroupDistributionChart(bloodData) {
    if (!bloodData.length) {
        return '<p class="no-data">No data available</p>';
    }
    
    const total = bloodData.reduce((sum, item) => sum + item.count, 0);
    
    return `
        <div class="pie-chart-summary">
            ${bloodData.map(item => `
                <div class="chart-item">
                    <div class="chart-label">
                        <span class="color-dot" style="background: ${getBloodGroupColor(item.blood_group)}"></span>
                        <span>${item.blood_group}</span>
                    </div>
                    <div class="chart-value">
                        <strong>${item.count}</strong>
                        <small>(${total > 0 ? ((item.count / total) * 100).toFixed(1) : 0}%)</small>
                    </div>
                </div>
            `).join('')}
        </div>
    `;
}

/**
 * Render age distribution chart
 * @param {Array} ageData - Age distribution data
 * @returns {string} - Chart HTML
 */
function renderAgeDistributionChart(ageData) {
    if (!ageData.length) {
        return '<p class="no-data">No data available</p>';
    }
    
    const maxCount = Math.max(...ageData.map(a => a.count));
    
    return `
        <div class="bar-chart">
            <div class="chart-bars">
                ${ageData.map(item => `
                    <div class="bar-wrapper">
                        <div class="bar" style="height: ${(item.count / maxCount) * 100}%">
                            <span class="bar-value">${item.count}</span>
                        </div>
                        <span class="bar-label">${item.age_group}</span>
                    </div>
                `).join('')}
            </div>
        </div>
    `;
}

/**
 * Render recent records list
 * @param {Array} records - Recent records data
 * @returns {string} - HTML content
 */
function renderRecentRecords(records) {
    if (!records.length) {
        return '<p class="no-data">No recent records</p>';
    }
    
    return `
        <div class="recent-list">
            ${records.map(record => `
                <div class="recent-item">
                    <div class="recent-info">
                        <strong>${record.name}</strong>
                        <small>${record.id || 'REC-' + record.id}</small>
                    </div>
                    <div class="recent-meta">
                        <span class="status-badge ${getStatusClass(record.status)}">
                            ${capitalizeFirst(record.status)}
                        </span>
                        <small>${formatDate(record.created_at_formatted)}</small>
                    </div>
                </div>
            `).join('')}
        </div>
    `;
}

/**
 * Render activity logs
 * @param {Array} logs - Activity logs data
 * @returns {string} - HTML content
 */
function renderActivityLogs(logs) {
    if (!logs.length) {
        return '<p class="no-data">No recent activity</p>';
    }
    
    return `
        <div class="activity-list">
            ${logs.map(log => `
                <div class="activity-item">
                    <div class="activity-info">
                        <strong>${log.action}</strong>
                        <p>${log.details}</p>
                    </div>
                    <div class="activity-time">
                        <small>${formatDate(log.created_at_formatted)}</small>
                    </div>
                </div>
            `).join('')}
        </div>
    `;
}

/**
 * Initialize analytics interactivity
 */
function initializeAnalyticsInteractivity() {
    // Add click handlers for chart items if needed
    const chartItems = document.querySelectorAll('.chart-item');
    chartItems.forEach(item => {
        item.addEventListener('click', function() {
            // Could show detailed breakdown or filter records
            const label = this.querySelector('.chart-label span:last-child').textContent;
            console.log('Clicked on:', label);
        });
    });
    
    // Add hover effects
    const bars = document.querySelectorAll('.bar');
    bars.forEach(bar => {
        bar.addEventListener('mouseenter', function() {
            this.style.transform = 'scaleY(1.05)';
            this.style.transition = 'transform 0.2s ease';
        });
        
        bar.addEventListener('mouseleave', function() {
            this.style.transform = 'scaleY(1)';
        });
    });
}

/**
 * Initialize refresh button
 */
function initializeRefreshButton() {
    const refreshBtn = document.querySelector('.analytics-actions .admin-btn');
    if (refreshBtn && refreshBtn.textContent.includes('Refresh')) {
        refreshBtn.addEventListener('click', refreshAnalytics);
    }
}

/**
 * Initialize date filters
 */
function initializeDateFilters() {
    const startDateInput = document.getElementById('analytics-start-date');
    const endDateInput = document.getElementById('analytics-end-date');
    const applyBtn = document.getElementById('apply-date-filter');
    
    if (applyBtn) {
        applyBtn.addEventListener('click', function() {
            const startDate = startDateInput?.value;
            const endDate = endDateInput?.value;
            
            loadAnalyticsData({ startDate, endDate });
        });
    }
}

/**
 * Refresh analytics data
 */
function refreshAnalytics() {
    const refreshBtn = document.querySelector('.analytics-actions .admin-btn');
    if (refreshBtn) {
        const originalText = refreshBtn.innerHTML;
        refreshBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Loading...';
        refreshBtn.disabled = true;
        
        loadAnalyticsData().finally(() => {
            refreshBtn.innerHTML = originalText;
            refreshBtn.disabled = false;
        });
    }
}

/**
 * Export analytics data
 */
function exportAnalytics() {
    // This could generate a CSV or PDF report
    showMessage('Export functionality coming soon!', 'info');
}

/**
 * Show loading state
 * @param {HTMLElement} container - Container to show loading in
 */
function showLoadingState(container) {
    container.innerHTML = `
        <div class="loading-state">
            <div class="loading-spinner">
                <i class="fa-solid fa-spinner fa-spin"></i>
                <p>Loading analytics...</p>
            </div>
        </div>
    `;
}

/**
 * Show error state
 * @param {HTMLElement} container - Container to show error in
 * @param {Error} error - Error that occurred
 */
function showErrorState(container, error) {
    container.innerHTML = `
        <div class="error-state">
            <div class="error-state-icon">
                <i class="fa-solid fa-exclamation-triangle"></i>
            </div>
            <h4>Error Loading Analytics</h4>
            <p>${error.message || 'Unable to load analytics. Please try again.'}</p>
            <button class="admin-btn primary" onclick="loadAnalyticsData()">
                <i class="fa-solid fa-refresh"></i> Retry
            </button>
        </div>
    `;
}

/**
 * Show message to user
 * @param {string} message - Message to display
 * @param {string} type - Message type (success, error, warning, info)
 */
function showMessage(message, type) {
    // Try to use parent's message function if available
    if (window.parent && window.parent.showMessage) {
        window.parent.showMessage(message, type);
        return;
    }
    
    // Try to use global showMessage function
    if (window.showMessage) {
        window.showMessage(message, type);
        return;
    }
    
    // Fallback to alert
    console.log(`${type.toUpperCase()}: ${message}`);
}

// Utility functions
function getGenderColor(gender) {
    switch (gender?.toLowerCase()) {
        case 'male': return '#007bff';
        case 'female': return '#e91e63';
        case 'other': return '#6c757d';
        default: return '#6c757d';
    }
}

function getBloodGroupColor(bloodGroup) {
    const colors = {
        'A+': '#ff6b6b', 'A-': '#ff9999',
        'B+': '#4ecdc4', 'B-': '#7eddd6',
        'AB+': '#45b7d1', 'AB-': '#74c7e3',
        'O+': '#96ceb4', 'O-': '#b4e7ce',
        'Unknown': '#6c757d'
    };
    return colors[bloodGroup] || '#6c757d';
}

function formatMonth(monthStr) {
    if (!monthStr) return '';
    const [year, month] = monthStr.split('-');
    const date = new Date(year, month - 1);
    return date.toLocaleDateString('en-US', { month: 'short', year: '2-digit' });
}

function getStatusClass(status) {
    switch (status?.toLowerCase()) {
        case 'approved': return 'success';
        case 'rejected': return 'danger';
        case 'pending': return 'warning';
        default: return 'secondary';
    }
}

function capitalizeFirst(str) {
    return str.charAt(0).toUpperCase() + str.slice(1).toLowerCase();
}

function formatDate(dateStr) {
    if (!dateStr) return 'N/A';
    try {
        return new Date(dateStr).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch {
        return dateStr;
    }
}

// Add CSS for charts if not already present
if (!document.querySelector('#analytics-charts-css')) {
    const style = document.createElement('style');
    style.id = 'analytics-charts-css';
    style.textContent = `
        .analytics-dashboard {
            padding: 20px;
        }
        .analytics-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .analytics-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .analytics-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }
        .analytics-card.total .analytics-icon { background: #007bff; }
        .analytics-card.approved .analytics-icon { background: #28a745; }
        .analytics-card.pending .analytics-icon { background: #ffc107; }
        .analytics-card.rejected .analytics-icon { background: #dc3545; }
        .analytics-info h3 {
            margin: 0 0 5px 0;
            font-size: 28px;
            font-weight: bold;
        }
        .analytics-info p {
            margin: 0 0 5px 0;
            color: #6c757d;
        }
        .analytics-charts {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .chart-container {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .chart-header h4 {
            margin: 0 0 20px 0;
            color: #333;
        }
        .bar-chart {
            height: 200px;
        }
        .chart-bars {
            display: flex;
            align-items: end;
            height: 100%;
            gap: 10px;
        }
        .bar-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            height: 100%;
        }
        .bar {
            width: 100%;
            background: #007bff;
            border-radius: 4px 4px 0 0;
            display: flex;
            align-items: start;
            justify-content: center;
            padding-top: 5px;
            min-height: 10px;
        }
        .bar-value {
            color: white;
            font-size: 12px;
            font-weight: bold;
        }
        .bar-label {
            margin-top: 5px;
            font-size: 11px;
            text-align: center;
        }
        .pie-chart-summary {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .chart-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #eee;
        }
        .chart-label {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .color-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
        }
        .analytics-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
        }
        .detail-section {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .detail-section h4 {
            margin: 0 0 15px 0;
            color: #333;
        }
        .recent-list, .activity-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .recent-item, .activity-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            border-radius: 4px;
            background: #f8f9fa;
        }
        .recent-info strong, .activity-info strong {
            display: block;
            margin-bottom: 2px;
        }
        .recent-info small, .activity-info small {
            color: #6c757d;
        }
        .recent-meta {
            text-align: right;
        }
        .activity-time {
            text-align: right;
        }
        .no-data {
            text-align: center;
            color: #6c757d;
            padding: 40px;
        }
    `;
    document.head.appendChild(style);
}

// Export functions for global access
window.loadAnalyticsData = loadAnalyticsData;
window.refreshAnalytics = refreshAnalytics;
window.exportAnalytics = exportAnalytics;
