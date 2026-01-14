// User data storage (in a real application, this would be a database)
let users = JSON.parse(localStorage.getItem('users')) || [];

// Appointment data storage
let appointments = JSON.parse(localStorage.getItem('appointments')) || [];

// Handle signup
function handleSignup(event) {
    event.preventDefault();
    
    const role = document.getElementById('role').value;
    const username = document.getElementById('username').value;
    const email = document.getElementById('email').value;
    const password = document.getElementById('password').value;

    // Check if username already exists
    if (users.some(user => user.username === username)) {
        document.getElementById('error-message').textContent = 'Username already exists';
        return false;
    }

    // Add new user
    users.push({
        role,
        username,
        email,
        password,
        id: Date.now() // Simple unique ID
    });

    // Save to localStorage
    localStorage.setItem('users', JSON.stringify(users));
    
    // Redirect to login page
    window.location.href = 'login.html';
    return false;
}

// Handle login
function handleLogin(event) {
    event.preventDefault();
    
    const role = document.getElementById('role').value;
    const username = document.getElementById('username').value;
    const password = document.getElementById('password').value;

    // Find user
    const user = users.find(u => 
        u.username === username && 
        u.password === password && 
        u.role === role
    );

    if (user) {
        // Store current user in session
        sessionStorage.setItem('currentUser', JSON.stringify(user));
        
        // Redirect based on role
        if (role === 'admin') {
            window.location.href = 'admin.html';
        } else if (role === 'doctor') {
            window.location.href = 'doctor.html';
        } else {
            window.location.href = 'patient.html';
        }
    } else {
        document.getElementById('error-message').textContent = 'Invalid credentials';
    }
    return false;
}

// Admin functions
function loadDoctors() {
    document.getElementById('doctorsSection').style.display = 'block';
    document.getElementById('patientsSection').style.display = 'none';
    
    const doctors = users.filter(user => user.role === 'doctor');
    const doctorsTableBody = document.getElementById('doctorsTableBody');
    doctorsTableBody.innerHTML = '';

    doctors.forEach(doctor => {
        const doctorAppointments = appointments.filter(apt => apt.doctorId === doctor.id);
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${doctor.username}</td>
            <td>${doctor.email}</td>
            <td>${doctor.specialization || 'General'}</td>
            <td>${doctorAppointments.length}</td>
            <td>
                <button class="btn btn-warning btn-sm" onclick="editDoctor(${doctor.id})">
                    <i class="mdi mdi-pencil"></i>
                </button>
                <button class="btn btn-danger btn-sm" onclick="deleteUser(${doctor.id})">
                    <i class="mdi mdi-delete"></i>
                </button>
            </td>
        `;
        doctorsTableBody.appendChild(row);
    });
}

function loadPatients() {
    document.getElementById('doctorsSection').style.display = 'none';
    document.getElementById('patientsSection').style.display = 'block';
    
    const patients = users.filter(user => user.role === 'patient');
    const patientsTableBody = document.getElementById('patientsTableBody');
    patientsTableBody.innerHTML = '';

    patients.forEach(patient => {
        const patientAppointments = appointments.filter(apt => apt.patientId === patient.id);
        const lastAppointment = patientAppointments.length > 0 
            ? patientAppointments.sort((a, b) => new Date(b.date) - new Date(a.date))[0]
            : null;

        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${patient.username}</td>
            <td>${patient.email}</td>
            <td>${patientAppointments.length}</td>
            <td>${lastAppointment ? lastAppointment.date : 'Never'}</td>
            <td>
                <button class="btn btn-warning btn-sm" onclick="editPatient(${patient.id})">
                    <i class="mdi mdi-pencil"></i>
                </button>
                <button class="btn btn-danger btn-sm" onclick="deleteUser(${patient.id})">
                    <i class="mdi mdi-delete"></i>
                </button>
            </td>
        `;
        patientsTableBody.appendChild(row);
    });
}

function addDoctor() {
    const username = document.getElementById('doctorUsername').value;
    const email = document.getElementById('doctorEmail').value;
    const specialization = document.getElementById('doctorSpecialization').value;
    const password = document.getElementById('doctorPassword').value;

    if (!username || !email || !specialization || !password) {
        showAlert('Please fill in all fields', 'danger', 'doctorAlert');
        return;
    }

    if (users.some(user => user.username === username)) {
        showAlert('Username already exists', 'danger', 'doctorAlert');
        return;
    }

    const newDoctor = {
        id: Date.now(),
        username,
        email,
        password,
        role: 'doctor',
        specialization
    };

    users.push(newDoctor);
    localStorage.setItem('users', JSON.stringify(users));
    
    showAlert('Doctor added successfully', 'success', 'doctorAlert');
    clearDoctorForm();
    loadDoctors();
}

function addPatient() {
    const username = document.getElementById('patientUsername').value;
    const email = document.getElementById('patientEmail').value;
    const password = document.getElementById('patientPassword').value;

    if (!username || !email || !password) {
        showAlert('Please fill in all fields', 'danger', 'patientAlert');
        return;
    }

    if (users.some(user => user.username === username)) {
        showAlert('Username already exists', 'danger', 'patientAlert');
        return;
    }

    const newPatient = {
        id: Date.now(),
        username,
        email,
        password,
        role: 'patient'
    };

    users.push(newPatient);
    localStorage.setItem('users', JSON.stringify(users));
    
    showAlert('Patient added successfully', 'success', 'patientAlert');
    clearPatientForm();
    loadPatients();
}

function editDoctor(doctorId) {
    const doctor = users.find(user => user.id === doctorId);
    if (doctor) {
        document.getElementById('doctorUsername').value = doctor.username;
        document.getElementById('doctorEmail').value = doctor.email;
        document.getElementById('doctorSpecialization').value = doctor.specialization || '';
        document.getElementById('doctorPassword').value = doctor.password;
        
        document.getElementById('addDoctorBtn').style.display = 'none';
        document.getElementById('updateDoctorBtn').style.display = 'block';
        document.getElementById('updateDoctorBtn').setAttribute('data-doctor-id', doctorId);
    }
}

function editPatient(patientId) {
    const patient = users.find(user => user.id === patientId);
    if (patient) {
        document.getElementById('patientUsername').value = patient.username;
        document.getElementById('patientEmail').value = patient.email;
        document.getElementById('patientPassword').value = patient.password;
        
        document.getElementById('addPatientBtn').style.display = 'none';
        document.getElementById('updatePatientBtn').style.display = 'block';
        document.getElementById('updatePatientBtn').setAttribute('data-patient-id', patientId);
    }
}

function updateDoctor() {
    const doctorId = parseInt(document.getElementById('updateDoctorBtn').getAttribute('data-doctor-id'));
    const doctorIndex = users.findIndex(user => user.id === doctorId);
    
    if (doctorIndex !== -1) {
        users[doctorIndex] = {
            ...users[doctorIndex],
            username: document.getElementById('doctorUsername').value,
            email: document.getElementById('doctorEmail').value,
            specialization: document.getElementById('doctorSpecialization').value,
            password: document.getElementById('doctorPassword').value
        };
        
        localStorage.setItem('users', JSON.stringify(users));
        showAlert('Doctor updated successfully', 'success', 'doctorAlert');
        clearDoctorForm();
        loadDoctors();
    }
}

function updatePatient() {
    const patientId = parseInt(document.getElementById('updatePatientBtn').getAttribute('data-patient-id'));
    const patientIndex = users.findIndex(user => user.id === patientId);
    
    if (patientIndex !== -1) {
        users[patientIndex] = {
            ...users[patientIndex],
            username: document.getElementById('patientUsername').value,
            email: document.getElementById('patientEmail').value,
            password: document.getElementById('patientPassword').value
        };
        
        localStorage.setItem('users', JSON.stringify(users));
        showAlert('Patient updated successfully', 'success', 'patientAlert');
        clearPatientForm();
        loadPatients();
    }
}

function clearDoctorForm() {
    document.getElementById('doctorUsername').value = '';
    document.getElementById('doctorEmail').value = '';
    document.getElementById('doctorSpecialization').value = '';
    document.getElementById('doctorPassword').value = '';
    
    document.getElementById('addDoctorBtn').style.display = 'block';
    document.getElementById('updateDoctorBtn').style.display = 'none';
}

function clearPatientForm() {
    document.getElementById('patientUsername').value = '';
    document.getElementById('patientEmail').value = '';
    document.getElementById('patientPassword').value = '';
    
    document.getElementById('addPatientBtn').style.display = 'block';
    document.getElementById('updatePatientBtn').style.display = 'none';
}

function showAlert(message, type, alertId) {
    const alertDiv = document.getElementById(alertId);
    alertDiv.innerHTML = `
        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${message}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    `;
}

// Initialize admin page
if (window.location.pathname.includes('admin.html')) {
    document.addEventListener('DOMContentLoaded', () => {
        loadDoctors();
        
        // Search functionality for doctors
        document.getElementById('searchDoctors').addEventListener('keyup', function() {
            const value = this.value.toLowerCase();
            const rows = document.querySelectorAll('#doctorsTableBody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(value) ? '' : 'none';
            });
        });

        // Search functionality for patients
        document.getElementById('searchPatients').addEventListener('keyup', function() {
            const value = this.value.toLowerCase();
            const rows = document.querySelectorAll('#patientsTableBody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(value) ? '' : 'none';
            });
        });
    });
}

// Patient Dashboard Functions
function loadAppointments() {
    const currentUser = JSON.parse(sessionStorage.getItem('currentUser'));
    const patientAppointments = appointments.filter(apt => apt.patientId === currentUser.id);
    
    const appointmentsTableBody = document.getElementById('appointmentsTableBody');
    appointmentsTableBody.innerHTML = '';
    
    patientAppointments.forEach(apt => {
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${apt.date}</td>
            <td>${apt.time}</td>
            <td>${apt.doctorName}</td>
            <td>${apt.status}</td>
            <td>
                <button class="btn btn-danger btn-sm" onclick="cancelAppointment(${apt.id})">Cancel</button>
            </td>
        `;
        appointmentsTableBody.appendChild(row);
    });
    
    document.getElementById('appointmentsSection').style.display = 'block';
    document.getElementById('bookAppointmentSection').style.display = 'none';
}

function loadDoctors() {
    const doctors = users.filter(user => user.role === 'doctor');
    const doctorSelect = document.getElementById('doctor');
    const doctorsTableBody = document.getElementById('doctorsTableBody');
    
    // Populate doctor select
    doctorSelect.innerHTML = '<option value="">Select a doctor</option>';
    doctors.forEach(doctor => {
        doctorSelect.innerHTML += `<option value="${doctor.id}">${doctor.username}</option>`;
    });
    
    // Populate doctors table
    doctorsTableBody.innerHTML = '';
    doctors.forEach(doctor => {
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${doctor.username}</td>
            <td>${doctor.specialization || 'General'}</td>
            <td>Available</td>
        `;
        doctorsTableBody.appendChild(row);
    });
    
    document.getElementById('appointmentsSection').style.display = 'none';
    document.getElementById('bookAppointmentSection').style.display = 'block';
}

function bookAppointment() {
    const currentUser = JSON.parse(sessionStorage.getItem('currentUser'));
    const doctorId = document.getElementById('doctor').value;
    const date = document.getElementById('appointmentDate').value;
    const time = document.getElementById('appointmentTime').value;
    const reason = document.getElementById('reason').value;
    
    if (!doctorId || !date || !time || !reason) {
        alert('Please fill in all fields');
        return;
    }
    
    const doctor = users.find(user => user.id === parseInt(doctorId));
    
    const newAppointment = {
        id: Date.now(),
        patientId: currentUser.id,
        patientName: currentUser.username,
        doctorId: doctor.id,
        doctorName: doctor.username,
        date,
        time,
        reason,
        status: 'scheduled',
        notes: ''
    };
    
    appointments.push(newAppointment);
    localStorage.setItem('appointments', JSON.stringify(appointments));
    
    alert('Appointment booked successfully!');
    loadAppointments();
}

function cancelAppointment(appointmentId) {
    if (confirm('Are you sure you want to cancel this appointment?')) {
        const appointmentIndex = appointments.findIndex(apt => apt.id === appointmentId);
        if (appointmentIndex !== -1) {
            appointments[appointmentIndex].status = 'cancelled';
            localStorage.setItem('appointments', JSON.stringify(appointments));
            loadAppointments();
        }
    }
}

// Doctor Dashboard Functions
function loadTodayAppointments() {
    const currentUser = JSON.parse(sessionStorage.getItem('currentUser'));
    const today = new Date().toISOString().split('T')[0];
    const doctorAppointments = appointments.filter(apt => 
        apt.doctorId === currentUser.id && 
        apt.date === today && 
        apt.status !== 'cancelled'
    );
    
    const appointmentsTableBody = document.getElementById('todayAppointmentsTableBody');
    appointmentsTableBody.innerHTML = '';
    
    doctorAppointments.forEach(apt => {
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${apt.time}</td>
            <td>${apt.patientName}</td>
            <td>${apt.reason}</td>
            <td>${apt.status}</td>
            <td>
                <button class="btn btn-primary btn-sm" onclick="viewAppointment(${apt.id})">View</button>
            </td>
        `;
        appointmentsTableBody.appendChild(row);
    });
    
    document.getElementById('todayAppointmentsSection').style.display = 'block';
    document.getElementById('allAppointmentsSection').style.display = 'none';
}

function loadAllAppointments() {
    const currentUser = JSON.parse(sessionStorage.getItem('currentUser'));
    const doctorAppointments = appointments.filter(apt => apt.doctorId === currentUser.id);
    
    const appointmentsTableBody = document.getElementById('allAppointmentsTableBody');
    appointmentsTableBody.innerHTML = '';
    
    doctorAppointments.forEach(apt => {
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${apt.date}</td>
            <td>${apt.time}</td>
            <td>${apt.patientName}</td>
            <td>${apt.reason}</td>
            <td>${apt.status}</td>
            <td>
                <button class="btn btn-primary btn-sm" onclick="viewAppointment(${apt.id})">View</button>
            </td>
        `;
        appointmentsTableBody.appendChild(row);
    });
    
    document.getElementById('todayAppointmentsSection').style.display = 'none';
    document.getElementById('allAppointmentsSection').style.display = 'block';
}

function viewAppointment(appointmentId) {
    const appointment = appointments.find(apt => apt.id === appointmentId);
    if (appointment) {
        document.getElementById('modalPatientName').value = appointment.patientName;
        document.getElementById('modalDateTime').value = `${appointment.date} ${appointment.time}`;
        document.getElementById('modalReason').value = appointment.reason;
        document.getElementById('modalStatus').value = appointment.status;
        document.getElementById('modalNotes').value = appointment.notes || '';
        
        $('#appointmentModal').modal('show');
    }
}

function updateAppointment() {
    const appointmentId = appointments.find(apt => 
        apt.patientName === document.getElementById('modalPatientName').value &&
        apt.date + ' ' + apt.time === document.getElementById('modalDateTime').value
    ).id;
    
    const appointmentIndex = appointments.findIndex(apt => apt.id === appointmentId);
    if (appointmentIndex !== -1) {
        appointments[appointmentIndex].status = document.getElementById('modalStatus').value;
        appointments[appointmentIndex].notes = document.getElementById('modalNotes').value;
        
        localStorage.setItem('appointments', JSON.stringify(appointments));
        $('#appointmentModal').modal('hide');
        
        loadTodayAppointments();
        loadAllAppointments();
    }
}

// Initialize dashboards
if (window.location.pathname.includes('patient.html')) {
    document.addEventListener('DOMContentLoaded', () => {
        const currentUser = JSON.parse(sessionStorage.getItem('currentUser'));
        document.getElementById('patientName').textContent = currentUser.username;
        loadAppointments();
    });
}

if (window.location.pathname.includes('doctor.html')) {
    document.addEventListener('DOMContentLoaded', () => {
        const currentUser = JSON.parse(sessionStorage.getItem('currentUser'));
        document.getElementById('doctorName').textContent = currentUser.username;
        loadTodayAppointments();
        
        // Search functionality for appointments
        document.getElementById('searchAppointments').addEventListener('keyup', function() {
            const value = this.value.toLowerCase();
            const rows = document.querySelectorAll('#allAppointmentsTableBody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(value) ? '' : 'none';
            });
        });
    });
} 