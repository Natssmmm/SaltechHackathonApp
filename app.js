// Teacher Evaluation System - Frontend JavaScript

const API_URL = 'api.php';
let currentUser = null;
let currentRole = null;
let evaluationForms = {};
let selectedTeacherId = null;
let currentScores = {};

// Initialize app
document.addEventListener('DOMContentLoaded', () => {
    const token = localStorage.getItem('token');
    if (token) {
        verifyToken(token);
    }
    
    // Login form handler
    document.getElementById('loginForm').addEventListener('submit', handleLogin);
    
    // Forgot password form handler
    document.getElementById('forgotPasswordForm').addEventListener('submit', handleForgotPassword);
    
    // Signup form handler
    if (document.getElementById('signupForm')) {
        document.getElementById('signupForm').addEventListener('submit', handleSignup);
    }
    
    // Add user form handler
    document.getElementById('addUserForm').addEventListener('submit', handleAddUser);
    
    // Add teacher form handler
    if (document.getElementById('addTeacherForm')) {
        document.getElementById('addTeacherForm').addEventListener('submit', handleAddTeacher);
    }
    
    // Add program form handler
    if (document.getElementById('addProgramForm')) {
        document.getElementById('addProgramForm').addEventListener('submit', handleAddProgram);
    }
});

// API Helper function
async function apiCall(endpoint, method = 'GET', data = null) {
    const token = localStorage.getItem('token');
    const options = {
        method: method,
        headers: {
            'Content-Type': 'application/json'
        }
    };
    
    if (token) {
        options.headers['Authorization'] = `Bearer ${token}`;
    }
    
    if (data) {
        options.body = JSON.stringify(data);
    }
    
    try {
        // Use query parameter instead of path info for better compatibility
        const url = `${API_URL}?action=${endpoint}`;
        const response = await fetch(url, options);
        
        const text = await response.text();
        
        if (!text || text.trim() === '') {
            return { success: false, message: 'Empty response' };
        }
        
        const result = JSON.parse(text);
        
        // If response is not ok, throw error with message from server
        if (!response.ok) {
            throw new Error(result.message || `HTTP error! status: ${response.status}`);
        }
        
        return result;
    } catch (error) {
        console.error('API call error:', error);
        throw error;
    }
}

// Login handler
async function handleLogin(e) {
    e.preventDefault();
    const email = document.getElementById('loginEmail').value;
    const password = document.getElementById('loginPassword').value;
    const errorDiv = document.getElementById('loginError');
    
    try {
        const result = await apiCall('login', 'POST', { email, password });
        
        if (result.success) {
            localStorage.setItem('token', result.token);
            localStorage.setItem('user', JSON.stringify(result.user));
            currentUser = result.user;
            currentRole = result.user.role;
            
            errorDiv.classList.add('hidden');
            showApp();
        } else {
            errorDiv.textContent = result.message;
            errorDiv.classList.remove('hidden');
        }
    } catch (error) {
        errorDiv.textContent = 'Connection error. Please try again.';
        errorDiv.classList.remove('hidden');
    }
}

// Verify token on load
async function verifyToken(token) {
    try {
        const result = await apiCall('me');
        if (result.success) {
            currentUser = result.user;
            currentRole = result.user.role;
            showApp();
        } else {
            localStorage.removeItem('token');
            localStorage.removeItem('user');
        }
    } catch (error) {
        console.error('Token verification failed:', error);
    }
}

// Logout
async function logout() {
    try {
        await apiCall('logout', 'POST');
    } catch (error) {
        console.error('Logout error:', error);
    }
    
    localStorage.removeItem('token');
    localStorage.removeItem('user');
    currentUser = null;
    currentRole = null;
    
    document.getElementById('loginPage').classList.remove('hidden');
    document.getElementById('app').classList.add('hidden');
}

// Show signup form
function showSignup() {
    document.getElementById('loginPage').classList.add('hidden');
    document.getElementById('signupPage').classList.remove('hidden');
}

// Show login form
function showLogin() {
    document.getElementById('signupPage').classList.add('hidden');
    document.getElementById('forgotPasswordPage').classList.add('hidden');
    document.getElementById('loginPage').classList.remove('hidden');
}

// Show forgot password form
function showForgotPassword() {
    document.getElementById('loginPage').classList.add('hidden');
    document.getElementById('forgotPasswordPage').classList.remove('hidden');
    // Clear any previous messages
    document.getElementById('forgotError').classList.add('hidden');
    document.getElementById('forgotSuccess').classList.add('hidden');
}

// Handle forgot password
async function handleForgotPassword(e) {
    e.preventDefault();
    const email = document.getElementById('forgotEmail').value;
    const errorDiv = document.getElementById('forgotError');
    const successDiv = document.getElementById('forgotSuccess');
    
    errorDiv.classList.add('hidden');
    successDiv.classList.add('hidden');
    
    try {
        const result = await apiCall('forgot-password', 'POST', { email });
        
        if (result.success) {
            successDiv.textContent = result.message || 'Password reset instructions have been sent to your email.';
            successDiv.classList.remove('hidden');
        } else {
            errorDiv.textContent = result.message || 'Failed to process request';
            errorDiv.classList.remove('hidden');
        }
    } catch (error) {
        console.error('Forgot password error:', error);
        errorDiv.textContent = 'An error occurred. Please try again.';
        errorDiv.classList.remove('hidden');
    }
}

// Signup handler
async function handleSignup(e) {
    e.preventDefault();
    const name = document.getElementById('signupName').value;
    const email = document.getElementById('signupEmail').value;
    const password = document.getElementById('signupPassword').value;
    const role = document.getElementById('signupRole').value;
    const errorDiv = document.getElementById('signupError');
    
    try {
        const result = await apiCall('register', 'POST', { name, email, password, role });
        
        if (result.success) {
            showToast('Registration successful! Please login.', 'success');
            showLogin();
            // Clear form
            document.getElementById('signupForm').reset();
        } else {
            errorDiv.textContent = result.message;
            errorDiv.classList.remove('hidden');
        }
    } catch (error) {
        errorDiv.textContent = 'Connection error. Please try again.';
        errorDiv.classList.remove('hidden');
    }
}

// Show main application
async function showApp() {
    document.getElementById('loginPage').classList.add('hidden');
    document.getElementById('app').classList.remove('hidden');
    
    // Show user info in sidebar
    const roleDisplay = currentRole.charAt(0).toUpperCase() + currentRole.slice(1).replace('_', ' ');
    document.getElementById('userInfo').innerHTML = `<strong>${currentUser.name}</strong><br><small class="text-white-50">${roleDisplay}</small>`;
    
    setupNavigation();
}

// Setup navigation based on role
function setupNavigation() {
    const navMenu = document.getElementById('navMenu');
    let menuItems = [];
    
    // Common items - Dashboard for all roles
    menuItems.push({ icon: 'fa-home', label: 'Dashboard', page: 'dashboard' });
    
    // Role-specific items
    if (currentRole === 'admin') {
        menuItems.push({ icon: 'fa-users-cog', label: 'Users', page: 'users' });
        menuItems.push({ icon: 'fa-chalkboard-teacher', label: 'Teachers', page: 'teachers' });
        menuItems.push({ icon: 'fa-user-plus', label: 'Assignments', page: 'assignments' });
        menuItems.push({ icon: 'fa-file-alt', label: 'Reports', page: 'reports' });
        menuItems.push({ icon: 'fa-history', label: 'Audit Logs', page: 'auditLogs' });
    } else if (currentRole === 'teacher') {
        menuItems.push({ icon: 'fa-star', label: 'My Results', page: 'myResults' });
    } else if (currentRole === 'student') {
        menuItems.push({ icon: 'fa-clipboard-check', label: 'Evaluate', page: 'evaluation' });
    } else if (currentRole === 'program_head') {
        menuItems.push({ icon: 'fa-clipboard-check', label: 'Evaluate', page: 'evaluation' });
        menuItems.push({ icon: 'fa-file-alt', label: 'Reports', page: 'reports' });
    } else if (currentRole === 'dean') {
        menuItems.push({ icon: 'fa-clipboard-check', label: 'Evaluate', page: 'evaluation' });
        menuItems.push({ icon: 'fa-file-alt', label: 'Reports', page: 'reports' });
    }
    
    navMenu.innerHTML = menuItems.map(item => `
        <a class="nav-link" href="#" data-page="${item.page}" onclick="event.preventDefault(); navigateTo('${item.page}')">
            <i class="fas ${item.icon}"></i> ${item.label}
        </a>
    `).join('');
    
    // Show dashboard by default
    navigateTo('dashboard');
}

// Navigate to page
function navigateTo(page) {
    console.log('Navigating to:', page);
    
    // Hide all pages
    document.querySelectorAll('.dashboard, #evaluationPage, #reportsPage, #usersPage, #teachersPage, #auditLogsPage, #assignmentsPage').forEach(p => {
        p.classList.add('hidden');
    });
    
    // Update nav active state
    document.querySelectorAll('.nav-link').forEach(link => {
        link.classList.remove('active');
        if (link.dataset.page === page) {
            link.classList.add('active');
        }
    });
    
    // Show selected page
    switch (page) {
        case 'dashboard':
        case 'myResults':
            loadDashboard();
            break;
        case 'evaluation':
            document.getElementById('evaluationPage').classList.remove('hidden');
            loadEvaluationPage();
            break;
        case 'reports':
            document.getElementById('reportsPage').classList.remove('hidden');
            loadReports();
            break;
        case 'users':
            document.getElementById('usersPage').classList.remove('hidden');
            loadUsers();
            break;
        case 'teachers':
            document.getElementById('teachersPage').classList.remove('hidden');
            loadTeachers();
            break;
        case 'auditLogs':
            document.getElementById('auditLogsPage').classList.remove('hidden');
            loadAuditLogs();
            break;
        case 'assignments':
            document.getElementById('assignmentsPage').classList.remove('hidden');
            loadAssignments();
            break;
    }
}

// Load dashboard based on role
async function loadDashboard() {
    // Hide all other pages first
    document.querySelectorAll('.dashboard, #evaluationPage, #reportsPage, #usersPage, #teachersPage, #auditLogsPage, #assignmentsPage').forEach(p => {
        p.classList.add('hidden');
    });
    
    const dashboardMap = {
        'admin': 'adminDashboard',
        'dean': 'deanDashboard',
        'program_head': 'programHeadDashboard',
        'student': 'studentDashboard',
        'teacher': 'teacherDashboard'
    };
    
    document.getElementById(dashboardMap[currentRole]).classList.remove('hidden');
    
    try {
        const result = await apiCall('dashboard');
        
        if (result.success) {
            switch (currentRole) {
                case 'admin':
                    renderAdminDashboard(result.data);
                    break;
                case 'teacher':
                    renderTeacherDashboard(result.data);
                    break;
                case 'dean':
                    renderDeanDashboard(result.data);
                    break;
                case 'program_head':
                    renderProgramHeadDashboard(result.data);
                    break;
                case 'student':
                    renderStudentDashboard(result.data);
                    break;
            }
        }
    } catch (error) {
        console.error('Dashboard load error:', error);
    }
}

// Render admin dashboard
function renderAdminDashboard(data) {
    document.getElementById('totalEvaluations').textContent = data.total_evaluations;
    document.getElementById('totalUsers').textContent = data.total_users;
    document.getElementById('totalTeachers').textContent = data.total_teachers;
    document.getElementById('activeUsers').textContent = data.total_users;
    
    // Load programs
    loadProgramsForDropdowns();
    
    // Role distribution chart
    const roleCtx = document.getElementById('roleChart');
    if (roleCtx) {
        new Chart(roleCtx.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: data.by_role.map(r => r.role_type),
                datasets: [{
                    data: data.by_role.map(r => r.count),
                    backgroundColor: ['#3498db', '#27ae60', '#f39c12']
                }]
            }
        });
    }
    
    // Recent activity
    const activityHtml = data.recent_evaluations.map(e => `
        <div class="d-flex justify-content-between py-2 border-bottom">
            <span>${e.evaluator_name}</span>
            <span class="text-muted">${new Date(e.created_at).toLocaleDateString()}</span>
        </div>
    `).join('');
    document.getElementById('recentActivity').innerHTML = activityHtml || '<p class="text-muted">No recent activity</p>';
}

// Render dean dashboard
function renderDeanDashboard(data) {
    // Calculate overall program average
    let totalAvg = 0;
    let count = 0;
    if (data.programs && data.programs.length > 0) {
        data.programs.forEach(p => {
            if (p.avg_score) {
                totalAvg += parseFloat(p.avg_score);
                count++;
            }
        });
    }
    const overallAvg = count > 0 ? (totalAvg / count).toFixed(2) : '0.00';
    document.getElementById('deanProgramAverage').textContent = overallAvg;
    
    // Programs chart
    const progCtx = document.getElementById('programsChart');
    if (progCtx) {
        new Chart(progCtx.getContext('2d'), {
            type: 'bar',
            data: {
                labels: data.programs.map(p => p.name),
                datasets: [{
                    label: 'Average Score',
                    data: data.programs.map(p => p.avg_score || 0),
                    backgroundColor: '#3498db'
                }]
            },
            options: {
                scales: { y: { beginAtZero: true, max: 5 } }
            }
        });
    }
    
    // Teacher rankings
    const tbody = document.querySelector('#teacherRankingTable tbody');
    tbody.innerHTML = data.teacher_rankings.map((t, i) => `
        <tr>
            <td>${i + 1}</td>
            <td>${t.name}</td>
            <td>${t.program || 'N/A'}</td>
            <td><span class="badge bg-primary">${(t.composite_score || 0).toFixed(2)}</span></td>
            <td>${t.evaluation_count}</td>
        </tr>
    `).join('');
}

// Render teacher dashboard
function renderTeacherDashboard(data) {
    document.getElementById('teacherScore').textContent = data.composite_score || '0';
    document.getElementById('teacherEvaluations').textContent = data.total_evaluations || '0';
    document.getElementById('studentAvg').textContent = (data.scores?.student?.avg || 0).toFixed(2);
    document.getElementById('programHeadAvg').textContent = (data.scores?.program_head?.avg || 0).toFixed(2);
    document.getElementById('deanAvg').textContent = (data.scores?.dean?.avg || 0).toFixed(2);
    
    // Load student responses
    loadTeacherResponses();
}

// Load teacher responses
async function loadTeacherResponses() {
    try {
        const result = await apiCall('teacher-responses');
        console.log('Teacher responses result:', result);
        
        if (!result) {
            document.getElementById('teacherResponsesContainer').innerHTML = '<p class="text-warning">No response from server. Please check console.</p>';
            return;
        }
        
        if (result && result.success && result.data && result.data.length > 0) {
            const container = document.getElementById('teacherResponsesContainer');
            container.innerHTML = result.data.map(r => {
                let scores = [];
                try {
                    scores = r.scores ? JSON.parse(r.scores) : [];
                } catch (e) {
                    console.error('Error parsing scores:', e);
                    scores = [];
                }
                return `
                    <div class="card mb-2">
                        <div class="card-body">
                            <h6>Evaluator: ${r.is_anonymous ? 'Anonymous' : (r.evaluator_name || 'Unknown')}</h6>
                            <p><strong>Role:</strong> ${r.role_type}</p>
                            <p><strong>Scores:</strong> ${scores.join(', ')}</p>
                            <p><strong>Comments:</strong> ${r.comments || 'No comments'}</p>
                            <small class="text-muted">${new Date(r.created_at).toLocaleDateString()}</small>
                        </div>
                    </div>
                `;
            }).join('');
        } else {
            let debugMsg = '';
            if (result) {
                if (result.debug) {
                    debugMsg = `<p class="text-danger small">Debug: ${JSON.stringify(result.debug)}</p>`;
                } else if (result.message) {
                    debugMsg = `<p class="text-danger small">Error: ${result.message}</p>`;
                } else if (!result.success) {
                    debugMsg = '<p class="text-warning">Request was not successful.</p>';
                } else {
                    debugMsg = '<p class="text-muted">No evaluations yet. Make sure students have evaluated you.</p>';
                }
            } else {
                debugMsg = '<p class="text-warning">No data received from server.</p>';
            }
            document.getElementById('teacherResponsesContainer').innerHTML = debugMsg;
        }
    } catch (error) {
        console.error('Error loading responses:', error);
        let errorMsg = 'Error loading responses.';
        if (error.message) {
            errorMsg += ' Error: ' + error.message;
        }
        // Try to show more details if available
        if (result && result.message) {
            errorMsg += ' Server: ' + result.message;
        }
        document.getElementById('teacherResponsesContainer').innerHTML = `<p class="text-danger">${errorMsg}</p>`;
    }
}

// Render program head dashboard
function renderProgramHeadDashboard(data) {
    document.getElementById('programAverage').textContent = (data.program_average || 0).toFixed(2);
    
    const tbody = document.querySelector('#programTeachersTable tbody');
    tbody.innerHTML = data.teachers.map(t => `
        <tr>
            <td>${t.name}</td>
            <td><span class="badge bg-primary">${(t.composite_score || 0).toFixed(2)}</span></td>
            <td>${t.evaluation_count}</td>
            <td>
                <button class="btn btn-sm btn-info" onclick="viewTeacherResults(${t.id})">View Results</button>
            </td>
        </tr>
    `).join('');
}

// Render student dashboard
function renderStudentDashboard(data) {
    document.getElementById('pendingCount').textContent = data.pending_evaluations.length;
    document.getElementById('completedCount').textContent = data.completed_count;
    
    const tbody = document.querySelector('#pendingEvaluationsTable tbody');
    tbody.innerHTML = data.pending_evaluations.map(t => `
        <tr>
            <td>${t.name}</td>
            <td>${t.program || 'N/A'}</td>
            <td>
                <button class="btn btn-sm btn-primary" onclick="evaluateTeacher(${t.id}, '${t.name}')">Evaluate</button>
            </td>
        </tr>
    `).join('') || '<tr><td colspan="3" class="text-center text-muted">No pending evaluations</td></tr>';
    
    // Also show completed evaluations
    renderCompletedEvaluations(data.completed_evaluations || []);
}

// Render completed evaluations
function renderCompletedEvaluations(evaluations) {
    const container = document.getElementById('completedEvaluationsContainer');
    if (!container) return;
    
    container.innerHTML = evaluations.map(e => `
        <tr>
            <td>${e.teacher_name}</td>
            <td>${new Date(e.created_at).toLocaleDateString()}</td>
            <td><span class="badge bg-success">Completed</span></td>
        </tr>
    `).join('') || '<tr><td colspan="3" class="text-center text-muted">No completed evaluations yet</td></tr>';
}

// Load evaluation page
async function loadEvaluationPage() {
    document.getElementById('evaluationPage').classList.remove('hidden');
    
    try {
        // Get evaluation forms
        const formsResult = await apiCall('evaluation-forms');
        if (formsResult.success) {
            formsResult.data.forEach(form => {
                try {
                    evaluationForms[form.role_type] = {
                        criteria: form.criteria ? JSON.parse(form.criteria) : [],
                        weight: parseFloat(form.weight) || 0
                    };
                } catch (e) {
                    console.error('Error parsing form criteria:', e);
                    evaluationForms[form.role_type] = {
                        criteria: [],
                        weight: parseFloat(form.weight) || 0
                    };
                }
            });
        }
        
        // Get teachers based on role
        let teachersEndpoint = currentRole === 'student' ? 'my-teachers' : 'teachers';
        const teachersResult = await apiCall(teachersEndpoint);
        
        if (teachersResult.success) {
            const select = document.getElementById('teacherSelect');
            if (teachersResult.data && teachersResult.data.length > 0) {
                select.innerHTML = '<option value="">Select a teacher...</option>' + 
                    teachersResult.data.map(t => `<option value="${t.id}">${t.name}</option>`).join('');
            } else {
                select.innerHTML = '<option value="">No teachers available</option>';
            }
            
            select.addEventListener('change', (e) => {
                if (e.target.value) {
                    const teacher = teachersResult.data.find(t => t.id == e.target.value);
                    selectedTeacherId = e.target.value;
                    showEvaluationForm(teacher.name);
                }
            });
        } else {
            // Show error message
            const select = document.getElementById('teacherSelect');
            select.innerHTML = '<option value="">Error loading teachers</option>';
            console.error('Teachers error:', teachersResult.message);
        }
    } catch (error) {
        console.error('Evaluation page error:', error);
    }
}

// Show evaluation form
function showEvaluationForm(teacherName) {
    document.getElementById('selectedTeacherName').textContent = `Evaluating: ${teacherName}`;
    const criteria = evaluationForms[currentRole]?.criteria || [];
    currentScores = {};
    
    const container = document.getElementById('criteriaContainer');
    container.innerHTML = criteria.map(criterion => `
        <div class="criteria-item">
            <label class="form-label fw-bold">${criterion}</label>
            <div class="d-flex gap-2 mt-2">
                ${[1,2,3,4,5].map(score => `
                    <span class="score-badge" data-criterion="${criterion}" data-score="${score}" 
                          onclick="selectScore('${criterion}', ${score})">${score}</span>
                `).join('')}
            </div>
            <div class="mt-2">
                ${[1,2,3,4,5].map(score => `<i class="fas fa-star rating-star ${currentScores[criterion] >= score ? '' : 'inactive'}" 
                    data-criterion="${criterion}" data-score="${score}" onclick="selectScore('${criterion}', ${score})"></i>`).join('')}
            </div>
        </div>
    `).join('');
}

// Select score for criteria
function selectScore(criterion, score) {
    currentScores[criterion] = score;
    
    // Update UI
    const criterionItem = document.querySelector(`[data-criterion="${criterion}"]`).closest('.criteria-item');
    criterionItem.querySelectorAll('.score-badge').forEach(badge => {
        badge.classList.toggle('selected', parseInt(badge.dataset.score) <= score);
    });
    criterionItem.querySelectorAll('.rating-star').forEach(star => {
        star.classList.toggle('inactive', parseInt(star.dataset.score) > score);
    });
}

// Evaluate teacher from student dashboard
function evaluateTeacher(teacherId, teacherName) {
    selectedTeacherId = teacherId;
    loadEvaluationPage().then(() => {
        document.getElementById('teacherSelect').value = teacherId;
        showEvaluationForm(teacherName);
    });
}

// Submit evaluation
async function submitEvaluation() {
    const criteria = evaluationForms[currentRole]?.criteria || [];
    const scores = {};
    let allFilled = true;
    
    criteria.forEach(criterion => {
        if (currentScores[criterion]) {
            scores[criterion] = currentScores[criterion];
        } else {
            allFilled = false;
        }
    });
    
    if (!allFilled) {
        showToast('Please rate all criteria', 'error');
        return;
    }
    
    const comments = document.getElementById('evaluationComments').value;
    
    try {
        const result = await apiCall('evaluations', 'POST', {
            teacher_id: selectedTeacherId,
            scores: scores,
            comments: comments
        });
        
        if (result.success) {
            showToast('Evaluation submitted successfully!', 'success');
            currentScores = {};
            document.getElementById('evaluationComments').value = '';
            loadDashboard();
        } else {
            showToast(result.message || 'Failed to submit evaluation', 'error');
        }
    } catch (error) {
        showToast('Error submitting evaluation', 'error');
    }
}

// View teacher results
async function viewTeacherResults(teacherId) {
    try {
        const result = await apiCall(`evaluation-results?teacher_id=${teacherId}`);
        
        if (result.success) {
            const data = result.data;
            const modalBody = document.getElementById('teacherResultsBody');
            modalBody.innerHTML = `
                <div class="text-center mb-4">
                    <h3>Composite Score: ${data.composite_score.toFixed(2)}</h3>
                    <p class="text-muted">Total Evaluations: ${data.total_evaluations}</p>
                </div>
                <div class="row text-center">
                    <div class="col-4">
                        <h5>Student</h5>
                        <p class="text-muted">Weight: 50%</p>
                        <h4>${data.scores.student.avg.toFixed(2)}</h4>
                        <small class="text-muted">${data.scores.student.count} evaluations</small>
                    </div>
                    <div class="col-4">
                        <h5>Program Head</h5>
                        <p class="text-muted">Weight: 30%</p>
                        <h4>${data.scores.program_head.avg.toFixed(2)}</h4>
                        <small class="text-muted">${data.scores.program_head.count} evaluations</small>
                    </div>
                    <div class="col-4">
                        <h5>Dean</h5>
                        <p class="text-muted">Weight: 20%</p>
                        <h4>${data.scores.dean.avg.toFixed(2)}</h4>
                        <small class="text-muted">${data.scores.dean.count} evaluations</small>
                    </div>
                </div>
            `;
            
            const modal = new bootstrap.Modal(document.getElementById('teacherResultsModal'));
            modal.show();
        }
    } catch (error) {
        console.error('Error loading results:', error);
    }
}

// Load reports
async function loadReports() {
    document.getElementById('reportsPage').classList.remove('hidden');
    
    try {
        const result = await apiCall('reports');
        console.log('Reports result:', result);
        
        if (result.success) {
            const tbody = document.querySelector('#reportsTable tbody');
            if (result.data && result.data.length > 0) {
                tbody.innerHTML = result.data.map(t => `
                    <tr>
                        <td>${t.name}</td>
                        <td>${t.program || 'N/A'}</td>
                        <td>${t.student_avg}</td>
                        <td>${t.program_head_avg}</td>
                        <td>${t.dean_avg}</td>
                        <td><span class="badge bg-primary">${t.final_score}</span></td>
                        <td>${t.total_evaluations}</td>
                    </tr>
                `).join('');
                
                // Add AI Analysis button if there are teachers
                if (currentRole === 'admin' || currentRole === 'dean' || currentRole === 'program_head') {
                    const aiButton = document.getElementById('aiAnalysisBtn');
                    if (aiButton) aiButton.style.display = 'inline-block';
                }
            } else {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No report data available</td></tr>';
            }
        } else {
            // Show error message
            const tbody = document.querySelector('#reportsTable tbody');
            tbody.innerHTML = `<tr><td colspan="7" class="text-center text-danger">Error: ${result.message || 'Failed to load reports'}</td></tr>`;
        }
    } catch (error) {
        console.error('Reports load error:', error);
        const tbody = document.querySelector('#reportsTable tbody');
        tbody.innerHTML = `<tr><td colspan="7" class="text-center text-danger">Error loading reports: ${error.message}</td></tr>`;
    }
}

// AI Analysis function
async function runAIAnalysis() {
    const aiResultDiv = document.getElementById('aiResult');
    const analyzeBtn = document.getElementById('aiAnalysisBtn');
    
    analyzeBtn.disabled = true;
    analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Analyzing...';
    aiResultDiv.innerHTML = '';
    aiResultDiv.classList.remove('hidden');
    
    try {
        console.log('Calling AI analysis endpoint...');
        const result = await apiCall('ai-analysis');
        console.log('AI Analysis result:', result);
        
        if (result && result.success && result.insights) {
            let html = '<div class="card mt-3">';
            html += '<div class="card-header bg-primary text-white"><i class="fas fa-robot"></i> AI Insight Analysis</div>';
            html += '<div class="card-body">';
            
            // Overall summary
            if (result.insights.overall) {
                html += `<h6 class="text-primary">Overall Summary</h6>`;
                html += `<p>${result.insights.overall}</p>`;
            }
            
            // Top performers
            if (result.insights.topPerformers && result.insights.topPerformers.length > 0) {
                html += `<h6 class="text-success mt-3"><i class="fas fa-trophy"></i> Top Performers</h6>`;
                html += '<ul class="list-group">';
                result.insights.topPerformers.forEach(teacher => {
                    html += `<li class="list-group-item d-flex justify-content-between align-items-center">`;
                    html += `${teacher.name}<span class="badge bg-success rounded-pill">${teacher.score}</span></li>`;
                });
                html += '</ul>';
            }
            
            // Needs improvement
            if (result.insights.needsImprovement && result.insights.needsImprovement.length > 0) {
                html += `<h6 class="text-warning mt-3"><i class="fas fa-exclamation-triangle"></i> Needs Improvement</h6>`;
                html += '<ul class="list-group">';
                result.insights.needsImprovement.forEach(teacher => {
                    html += `<li class="list-group-item d-flex justify-content-between align-items-center">`;
                    html += `${teacher.name}<span class="badge bg-warning rounded-pill">${teacher.score}</span></li>`;
                });
                html += '</ul>';
            }
            
            // Detailed insights
            if (result.insights.detailedInsights) {
                html += `<h6 class="text-info mt-3"><i class="fas fa-chart-line"></i> Detailed Insights</h6>`;
                result.insights.detailedInsights.forEach(insight => {
                    html += `<div class="alert alert-${insight.type}">`;
                    html += `<strong>${insight.teacher}:</strong> ${insight.message}`;
                    html += '</div>';
                });
            }
            
            // Recommendations
            if (result.insights.recommendations) {
                html += `<h6 class="text-secondary mt-3"><i class="fas fa-lightbulb"></i> Recommendations</h6>`;
                html += '<ul class="list-group">';
                result.insights.recommendations.forEach(rec => {
                    html += `<li class="list-group-item"><i class="fas fa-check-circle text-success me-2"></i>${rec}</li>`;
                });
                html += '</ul>';
            }
            
            html += '</div></div>';
            aiResultDiv.innerHTML = html;
        } else {
            aiResultDiv.innerHTML = `<div class="alert alert-warning">${result?.message || 'No insights available'}</div>`;
        }
    } catch (error) {
        console.error('AI Analysis error:', error);
        aiResultDiv.innerHTML = `<div class="alert alert-danger">Error running analysis. Please check console for details.</div>`;
    } finally {
        analyzeBtn.disabled = false;
        analyzeBtn.innerHTML = '<i class="fas fa-robot"></i> Run AI Analysis';
    }
}

// Export CSV
function exportCSV() {
    const table = document.getElementById('reportsTable');
    const rows = Array.from(table.querySelectorAll('tr'));
    
    const csv = rows.map(row => {
        const cells = Array.from(row.querySelectorAll('th, td'));
        return cells.map(cell => cell.textContent).join(',');
    }).join('\n');
    
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'evaluation_report.csv';
    a.click();
}

// Export PDF (simplified)
function exportPDF() {
    showToast('PDF export feature - Use browser print for full report', 'info');
}

// Load users (admin)
async function loadUsers() {
    console.log('Loading users...');
    try {
        const result = await apiCall('users');
        console.log('Users result:', result);
        
        document.getElementById('usersPage').classList.remove('hidden');
        
        if (result.success) {
            const tbody = document.querySelector('#usersTable tbody');
            tbody.innerHTML = result.data.map(u => `
                <tr>
                    <td>${u.name}</td>
                    <td>${u.email}</td>
                    <td><span class="badge bg-secondary">${u.role}</span></td>
                    <td>${new Date(u.created_at).toLocaleDateString()}</td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Users load error:', error);
    }
}

// Handle add user
async function handleAddUser(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);
    
    const data = {
        name: formData.get('name'),
        email: formData.get('email'),
        password: formData.get('password'),
        role: formData.get('role'),
        program_id: formData.get('program_id')
    };
    
    try {
        const result = await apiCall('users', 'POST', data);
        
        if (result.success) {
            showToast('User created successfully', 'success');
            bootstrap.Modal.getInstance(document.getElementById('addUserModal')).hide();
            form.reset();
            loadUsers();
        } else {
            showToast(result.message || 'Failed to create user', 'error');
        }
    } catch (error) {
        showToast('Error creating user', 'error');
    }
}

// Handle add teacher
async function handleAddTeacher(e) {
    e.preventDefault();
    
    const name = document.getElementById('teacherName').value;
    const email = document.getElementById('teacherEmail').value;
    const programId = document.getElementById('teacherProgram').value;
    
    // Generate a default password
    const password = 'teacher123';
    
    try {
        const result = await apiCall('register', 'POST', {
            name: name,
            email: email,
            password: password,
            role: 'teacher',
            program_id: programId
        });
        console.log('Add teacher result:', result);
        
        if (result.success) {
            showToast('Teacher added successfully!', 'success');
            bootstrap.Modal.getInstance(document.getElementById('addTeacherModal')).hide();
            document.getElementById('addTeacherForm').reset();
            loadTeachers();
        } else {
            showToast(result.message || 'Failed to add teacher', 'error');
        }
    } catch (error) {
        console.error('Add teacher error:', error);
        showToast('Error adding teacher: ' + (error.message || 'Unknown error'), 'error');
    }
}

// Load programs for dropdowns
async function loadProgramsForDropdowns() {
    try {
        const result = await apiCall('programs');
        
        if (result.success && result.data.length > 0) {
            // Update teacher program dropdown
            const teacherProgram = document.getElementById('teacherProgram');
            if (teacherProgram) {
                teacherProgram.innerHTML = '<option value="">Select Program...</option>' + 
                    result.data.map(p => `<option value="${p.id}">${p.name}</option>`).join('');
            }
            
            // Update edit teacher program dropdown
            const editTeacherProgram = document.getElementById('editTeacherProgram');
            if (editTeacherProgram) {
                editTeacherProgram.innerHTML = '<option value="">Select Program...</option>' + 
                    result.data.map(p => `<option value="${p.id}">${p.name}</option>`).join('');
            }
            
            // Update user program dropdown
            const userProgram = document.getElementById('userProgramSelect');
            if (userProgram) {
                userProgram.innerHTML = result.data.map(p => `<option value="${p.id}">${p.name}</option>`).join('');
            }
            
            // Update programs list on admin dashboard
            const programsList = document.getElementById('programsList');
            if (programsList) {
                programsList.innerHTML = `
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${result.data.map(p => `<tr><td>${p.code}</td><td>${p.name}</td><td><button class="btn btn-sm btn-danger" onclick="deleteProgram(${p.id})">Delete</button></td></tr>`).join('')}
                        </tbody>
                    </table>
                `;
            }
        }
    } catch (error) {
        console.error('Error loading programs:', error);
    }
}

// Handle add program
async function handleAddProgram(e) {
    e.preventDefault();
    
    const name = document.getElementById('programName').value;
    const code = document.getElementById('programCode').value;
    
    try {
        const result = await apiCall('programs', 'POST', { name: name, code: code });
        
        if (result.success) {
            showToast('Program added successfully!', 'success');
            bootstrap.Modal.getInstance(document.getElementById('addProgramModal')).hide();
            document.getElementById('addProgramForm').reset();
            loadProgramsForDropdowns();
            loadProgramsForDropdowns(); // Refresh dropdowns
        } else {
            showToast(result.message || 'Failed to add program', 'error');
        }
    } catch (error) {
        showToast('Error adding program', 'error');
    }
}

// Delete program
async function deleteProgram(programId) {
    if (!confirm('Are you sure you want to delete this program?')) return;
    
    try {
        const result = await apiCall(`programs?id=${programId}`, 'DELETE');
        
        if (result.success) {
            showToast('Program deleted successfully!', 'success');
            loadProgramsForDropdowns();
        } else {
            showToast(result.message || 'Failed to delete program', 'error');
        }
    } catch (error) {
        showToast('Error deleting program', 'error');
    }
}

// Load teachers (admin)
async function loadTeachers() {
    console.log('Loading teachers...');
    try {
        const result = await apiCall('teachers');
        console.log('Teachers result:', result);
        
        document.getElementById('teachersPage').classList.remove('hidden');
        
        if (result.success) {
            const tbody = document.querySelector('#teachersTable tbody');
            tbody.innerHTML = result.data.map(t => `
                <tr>
                    <td>${t.name}</td>
                    <td>${t.email}</td>
                    <td>${t.program_name || 'N/A'}</td>
                    <td>
                        <button class="btn btn-sm btn-info" onclick="viewTeacherResults(${t.id})">Results</button>
                        <button class="btn btn-sm btn-primary" onclick="editTeacher(${t.id}, '${t.name}', '${t.email}', ${t.program_id || 0})">Edit</button>
                        <button class="btn btn-sm btn-danger" onclick="deleteTeacher(${t.id})">Delete</button>
                    </td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Teachers load error:', error);
    }
}

// Delete teacher
async function deleteTeacher(teacherId) {
    if (!confirm('Are you sure you want to delete this teacher? This will also remove all their evaluations.')) return;
    
    try {
        const result = await apiCall('teachers', 'DELETE', { id: teacherId });
        
        if (result.success) {
            showToast('Teacher deleted successfully!', 'success');
            loadTeachers();
        } else {
            showToast(result.message || 'Failed to delete teacher', 'error');
        }
    } catch (error) {
        console.error('Delete teacher error:', error);
        showToast('Error deleting teacher: ' + (error.message || 'Unknown error'), 'error');
    }
}

// Edit teacher - show modal and populate data
function editTeacher(teacherId, name, email, programId) {
    document.getElementById('editTeacherId').value = teacherId;
    document.getElementById('editTeacherName').value = name;
    document.getElementById('editTeacherEmail').value = email;
    document.getElementById('editTeacherProgram').value = programId;
    
    const modal = new bootstrap.Modal(document.getElementById('editTeacherModal'));
    modal.show();
}

// Update teacher
async function updateTeacher(e) {
    e.preventDefault();
    
    const teacherId = document.getElementById('editTeacherId').value;
    const name = document.getElementById('editTeacherName').value;
    const email = document.getElementById('editTeacherEmail').value;
    const programId = document.getElementById('editTeacherProgram').value;
    
    try {
        const result = await apiCall('teachers', 'PUT', {
            id: teacherId,
            name: name,
            email: email,
            program_id: programId
        });
        
        if (result.success) {
            showToast('Teacher updated successfully!', 'success');
            bootstrap.Modal.getInstance(document.getElementById('editTeacherModal')).hide();
            loadTeachers();
        } else {
            showToast(result.message || 'Failed to update teacher', 'error');
        }
    } catch (error) {
        console.error('Update teacher error:', error);
        showToast('Error updating teacher: ' + (error.message || 'Unknown error'), 'error');
    }
}

// Load audit logs (admin)
async function loadAuditLogs() {
    document.getElementById('auditLogsPage').classList.remove('hidden');
    
    try {
        const result = await apiCall('audit-logs');
        
        if (result.success) {
            const tbody = document.querySelector('#auditLogsTable tbody');
            tbody.innerHTML = result.data.map(log => `
                <tr>
                    <td>${new Date(log.created_at).toLocaleString()}</td>
                    <td>${log.user_name || 'System'}</td>
                    <td><span class="badge bg-info">${log.action}</span></td>
                    <td>${log.description || ''}</td>
                    <td><code>${log.ip_address}</code></td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Audit logs load error:', error);
    }
}

// Toast notification
function showToast(message, type = 'info') {
    const toastContainer = document.querySelector('.toast-container');
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type} border-0`;
    toast.setAttribute('role', 'alert');
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    
    toastContainer.appendChild(toast);
    const bsToast = new bootstrap.Toast(toast);
    bsToast.show();
    
    setTimeout(() => toast.remove(), 5000);
}

// Load assignments (admin)
async function loadAssignments() {
    document.getElementById('assignmentsPage').classList.remove('hidden');
    
    try {
        // Load assignments
        const result = await apiCall('assignments');
        
        if (result.success) {
            const tbody = document.querySelector('#assignmentsTable tbody');
            tbody.innerHTML = result.data.map(a => `
                <tr>
                    <td>${a.teacher_name}</td>
                    <td>${a.student_name}</td>
                    <td>${a.academic_year}</td>
                    <td>${a.semester}</td>
                    <td>
                        <button class="btn btn-sm btn-danger" onclick="deleteAssignment(${a.id})">Delete</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-center text-muted">No assignments yet</td></tr>';
        }
        
        // Load teachers for dropdown
        const teachersResult = await apiCall('teachers');
        if (teachersResult.success) {
            const teacherSelect = document.getElementById('assignTeacherSelect');
            teacherSelect.innerHTML = '<option value="">Choose teacher...</option>' + 
                teachersResult.data.map(t => `<option value="${t.id}">${t.name}</option>`).join('');
        }
        
        // Load students for dropdown
        const studentsResult = await apiCall('users');
        if (studentsResult.success) {
            const studentSelect = document.getElementById('assignStudentSelect');
            const students = studentsResult.data.filter(u => u.role === 'student');
            studentSelect.innerHTML = '<option value="">Choose student...</option>' + 
                students.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
        }
        
        // Add form handler
        document.getElementById('assignForm').addEventListener('submit', handleAssign);
        
    } catch (error) {
        console.error('Assignments load error:', error);
    }
}

// Handle teacher assignment
async function handleAssign(e) {
    e.preventDefault();
    
    const teacherId = document.getElementById('assignTeacherSelect').value;
    const studentId = document.getElementById('assignStudentSelect').value;
    const year = document.getElementById('assignYear').value;
    const semester = document.getElementById('assignSemester').value;
    
    try {
        const result = await apiCall('assignments', 'POST', {
            teacher_id: teacherId,
            student_id: studentId,
            academic_year: year,
            semester: semester
        });
        
        if (result.success) {
            showToast('Teacher assigned to student successfully!', 'success');
            loadAssignments();
            bootstrap.Modal.getInstance(document.getElementById('assignTeacherModal')).hide();
        } else {
            showToast(result.message || 'Failed to assign teacher', 'error');
        }
    } catch (error) {
        showToast('Error assigning teacher', 'error');
    }
}

// Delete assignment
async function deleteAssignment(assignmentId) {
    if (!confirm('Are you sure you want to delete this assignment?')) return;
    
    try {
        const result = await apiCall(`assignments&id=${assignmentId}`, 'DELETE');
        
        if (result.success) {
            showToast('Assignment deleted successfully!', 'success');
            loadAssignments();
        } else {
            showToast(result.message || 'Failed to delete assignment', 'error');
        }
    } catch (error) {
        console.error('Delete error:', error);
        showToast('Error deleting assignment: ' + (error.message || 'Unknown error'), 'error');
    }
}
