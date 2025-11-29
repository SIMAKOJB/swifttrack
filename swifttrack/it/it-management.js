class ITManagementDashboard {
    constructor() {
        this.currentView = 'overview';
        this.charts = {};
        this.init();
    }

    init() {
        this.setupEventListeners();
        this.initCharts();
        this.startRealTimeUpdates();
        this.updateSystemTime();
        this.loadCurrentView();
    }

    setupEventListeners() {
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const view = item.getAttribute('data-view');
                this.switchView(view);
            });
        });

        document.getElementById('refresh-data').addEventListener('click', () => {
            this.refreshData();
        });

        document.querySelectorAll('.quick-action').forEach(action => {
            action.addEventListener('click', (e) => {
                this.handleQuickAction(e.target.closest('.quick-action'));
            });
        });

        document.querySelectorAll('.time-range .btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.time-range .btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                this.updateTimeRange(btn.textContent);
            });
        });

        document.querySelectorAll('.vulnerability-item .btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.handleVulnerabilityAction(btn);
            });
        });
    }

    switchView(viewName) {
        document.querySelectorAll('.view').forEach(view => {
            view.classList.remove('active');
        });
        
        document.querySelectorAll('.menu-item').forEach(item => {
            item.classList.remove('active');
        });

        document.getElementById(`${viewName}-view`).classList.add('active');
        document.querySelector(`[data-view="${viewName}"]`).classList.add('active');
        
        document.getElementById('page-title').textContent = this.getPageTitle(viewName);
        
        this.currentView = viewName;
        
        if (viewName === 'monitoring') {
            this.startLiveMonitoring();
        }
    }

    getPageTitle(viewName) {
        const titles = {
            'overview': 'System Overview',
            'monitoring': 'Live Monitoring',
            'servers': 'Server Management',
            'network': 'Network Infrastructure',
            'database': 'Database Administration',
            'security': 'Security Center',
            'logs': 'System Logs',
            'backup': 'Backup & Recovery',
            'users': 'User Management',
            'api': 'API Management',
            'settings': 'System Settings'
        };
        return titles[viewName] || 'IT Management';
    }

    initCharts() {
        this.initPerformanceChart();
        this.initCPUMemoryChart();
        this.initNetworkChart();
        this.initDatabaseChart();
        this.initAPIChart();
    }

    initPerformanceChart() {
        const ctx = document.getElementById('performance-chart').getContext('2d');
        this.charts.performance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00', '23:59'],
                datasets: [
                    {
                        label: 'CPU Usage',
                        data: [45, 52, 48, 65, 72, 68, 55],
                        borderColor: '#0ea5e9',
                        backgroundColor: 'rgba(14, 165, 233, 0.1)',
                        tension: 0.4,
                        fill: true
                    },
                    {
                        label: 'Memory Usage',
                        data: [60, 65, 58, 72, 78, 75, 68],
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        tension: 0.4,
                        fill: true
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: '#e5e7eb'
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    },
                    y: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    }
                }
            }
        });
    }

    initCPUMemoryChart() {
        const ctx = document.getElementById('cpu-memory-chart').getContext('2d');
        this.charts.cpuMemory = new Chart(ctx, {
            type: 'line',
            data: {
                labels: Array.from({length: 30}, (_, i) => `${i}s`),
                datasets: [
                    {
                        label: 'CPU',
                        data: this.generateRandomData(30, 40, 80),
                        borderColor: '#0ea5e9',
                        backgroundColor: 'rgba(14, 165, 233, 0.1)',
                        tension: 0.4,
                        fill: true
                    },
                    {
                        label: 'Memory',
                        data: this.generateRandomData(30, 50, 85),
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        tension: 0.4,
                        fill: true
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: '#e5e7eb'
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    },
                    y: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    }
                }
            }
        });
    }

    initNetworkChart() {
        const ctx = document.getElementById('network-chart').getContext('2d');
        this.charts.network = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Web', 'API', 'Database', 'Backup'],
                datasets: [{
                    label: 'Traffic (MB/s)',
                    data: [45, 28, 15, 8],
                    backgroundColor: [
                        'rgba(14, 165, 233, 0.8)',
                        'rgba(139, 92, 246, 0.8)',
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(245, 158, 11, 0.8)'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: '#e5e7eb'
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    },
                    y: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    }
                }
            }
        });
    }

    initDatabaseChart() {
        const ctx = document.getElementById('database-chart').getContext('2d');
        this.charts.database = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Queries', 'Connections', 'Cache', 'Storage'],
                datasets: [{
                    data: [45, 25, 20, 10],
                    backgroundColor: [
                        '#0ea5e9',
                        '#8b5cf6',
                        '#10b981',
                        '#f59e0b'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#e5e7eb'
                        }
                    }
                }
            }
        });
    }

    initAPIChart() {
        const ctx = document.getElementById('api-chart').getContext('2d');
        this.charts.api = new Chart(ctx, {
            type: 'line',
            data: {
                labels: Array.from({length: 20}, (_, i) => `${i*5}s`),
                datasets: [{
                    label: 'Response Time (ms)',
                    data: this.generateRandomData(20, 50, 200),
                    borderColor: '#8b5cf6',
                    backgroundColor: 'rgba(139, 92, 246, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: '#e5e7eb'
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    },
                    y: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: '#9ca3af'
                        }
                    }
                }
            }
        });
    }

    generateRandomData(count, min, max) {
        return Array.from({length: count}, () => 
            Math.floor(Math.random() * (max - min + 1)) + min
        );
    }

    startRealTimeUpdates() {
        setInterval(() => {
            this.updateResourceUsage();
            this.updateLiveCharts();
            this.addNewLogEntry();
        }, 2000);
    }

    updateResourceUsage() {
        document.querySelectorAll('.resource-fill').forEach(fill => {
            const currentValue = parseInt(fill.getAttribute('data-value'));
            const newValue = Math.max(10, Math.min(95, currentValue + (Math.random() * 10 - 5)));
            
            fill.style.width = `${newValue}%`;
            fill.setAttribute('data-value', newValue);
            
            const valueElement = fill.closest('.resource-item').querySelector('.resource-value');
            valueElement.textContent = `${Math.round(newValue)}%`;
            
            if (newValue > 80) {
                fill.classList.add('warning');
            } else {
                fill.classList.remove('warning');
            }
        });
    }

    updateLiveCharts() {
        if (this.charts.cpuMemory) {
            const cpuData = this.charts.cpuMemory.data.datasets[0].data;
            const memoryData = this.charts.cpuMemory.data.datasets[1].data;
            
            cpuData.shift();
            memoryData.shift();
            
            cpuData.push(Math.random() * 40 + 40);
            memoryData.push(Math.random() * 35 + 50);
            
            this.charts.cpuMemory.update('none');
        }

        if (this.charts.api) {
            const apiData = this.charts.api.data.datasets[0].data;
            apiData.shift();
            apiData.push(Math.random() * 150 + 50);
            this.charts.api.update('none');
        }
    }

    addNewLogEntry() {
        const logsContainer = document.querySelector('.logs-container');
        if (!logsContainer) return;

        const logTypes = [
            { type: 'info', message: 'User session started', level: 'INFO' },
            { type: 'info', message: 'Database query executed', level: 'INFO' },
            { type: 'warning', message: 'High memory usage detected', level: 'WARN' },
            { type: 'error', message: 'API endpoint timeout', level: 'ERROR' }
        ];

        const randomLog = logTypes[Math.floor(Math.random() * logTypes.length)];
        const time = new Date().toLocaleTimeString();

        const logEntry = document.createElement('div');
        logEntry.className = `log-entry ${randomLog.type}`;
        logEntry.innerHTML = `
            <span class="log-time">${time}</span>
            <span class="log-level">${randomLog.level}</span>
            <span class="log-message">${randomLog.message}</span>
        `;

        logsContainer.insertBefore(logEntry, logsContainer.firstChild);

        if (logsContainer.children.length > 50) {
            logsContainer.removeChild(logsContainer.lastChild);
        }
    }

    updateSystemTime() {
        const updateTime = () => {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', { 
                hour12: false,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            document.getElementById('current-time').textContent = timeString;
        };

        updateTime();
        setInterval(updateTime, 1000);
    }

    refreshData() {
        this.showNotification('Refreshing system data...', 'info');
        
        document.querySelectorAll('.stat-card').forEach(card => {
            card.style.transform = 'scale(0.95)';
            setTimeout(() => {
                card.style.transform = 'scale(1)';
            }, 300);
        });

        setTimeout(() => {
            this.showNotification('Data refreshed successfully', 'success');
        }, 1000);
    }

    handleQuickAction(button) {
        const action = button.querySelector('i').className;
        
        if (action.includes('redo')) {
            this.restartServices();
        } else if (action.includes('save')) {
            this.startBackup();
        } else if (action.includes('broom')) {
            this.clearCache();
        } else if (action.includes('power-off')) {
            this.emergencyStop();
        }
    }

    restartServices() {
        this.showNotification('Restarting system services...', 'warning');
        
        setTimeout(() => {
            this.showNotification('Services restarted successfully', 'success');
        }, 2000);
    }

    startBackup() {
        this.showNotification('Starting system backup...', 'info');
        
        setTimeout(() => {
            this.showNotification('Backup completed successfully', 'success');
        }, 3000);
    }

    clearCache() {
        this.showNotification('Clearing system cache...', 'info');
        
        setTimeout(() => {
            this.showNotification('Cache cleared successfully', 'success');
        }, 1500);
    }

    emergencyStop() {
        if (confirm('Are you sure you want to initiate emergency shutdown?')) {
            this.showNotification('Emergency shutdown initiated', 'danger');
        }
    }

    handleVulnerabilityAction(button) {
        const vulnerability = button.closest('.vulnerability-item');
        const severity = vulnerability.querySelector('.vuln-severity').textContent;
        
        if (button.textContent.includes('Fix Now')) {
            this.showNotification(`Fixing ${severity.toLowerCase()} vulnerability...`, 'warning');
            
            setTimeout(() => {
                vulnerability.style.opacity = '0.5';
                button.textContent = 'Fixed';
                button.disabled = true;
                this.showNotification('Vulnerability fixed successfully', 'success');
            }, 2000);
        }
    }

    updateTimeRange(range) {
        this.showNotification(`Time range updated to: ${range}`, 'info');
    }

    startLiveMonitoring() {
        this.showNotification('Live monitoring started', 'info');
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification-toast notification-${type}`;
        notification.innerHTML = `
            <div class="toast-content">
                <i class="fas fa-${this.getNotificationIcon(type)}"></i>
                <span>${message}</span>
            </div>
            <button class="toast-close">&times;</button>
        `;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            notification.classList.add('show');
        }, 100);
        
        setTimeout(() => {
            notification.classList.remove('show');
            setTimeout(() => {
                notification.remove();
            }, 300);
        }, 4000);
        
        notification.querySelector('.toast-close').addEventListener('click', () => {
            notification.classList.remove('show');
            setTimeout(() => {
                notification.remove();
            }, 300);
        });
    }

    getNotificationIcon(type) {
        const icons = {
            'success': 'check-circle',
            'warning': 'exclamation-triangle',
            'danger': 'exclamation-circle',
            'info': 'info-circle'
        };
        return icons[type] || 'info-circle';
    }

    loadCurrentView() {
        const savedView = localStorage.getItem('it-current-view') || 'overview';
        this.switchView(savedView);
    }
}

const itDashboard = new ITManagementDashboard();

document.addEventListener('DOMContentLoaded', () => {
    itDashboard.init();
});