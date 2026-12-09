<?php
/**
 * EduSync Admin: Classrooms & GPS Geo-Fence Configuration
 * Fully compliant with Section 3 & Section 8 of Geo-Fencing Specification
 */
$pageTitle = 'Classrooms & GPS Geo-Fencing Configuration';
require_once __DIR__ . '/../includes/header.php';
requireRole('Admin');
?>

<!-- Leaflet.js for Map Picker -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-1">Classroom Locations & Geo-Fences</h2>
        <p class="text-muted mb-0">Configure classroom coordinates, buildings, allowed perimeter radiuses, and GPS accuracy tolerances.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#classroomModal" onclick="openClassroomModal()">
        <i class="bi bi-geo-alt-fill me-1"></i>Add Classroom
    </button>
</div>

<!-- Info Alert explaining Haversine verification -->
<div class="alert alert-info border-0 shadow-sm d-flex align-items-center gap-3 mb-4">
    <div class="fs-3 text-primary"><i class="bi bi-broadcast-pin"></i></div>
    <div class="small">
        <strong>Haversine Geo-Fencing Security:</strong>
        When a student scans the dynamic attendance QR code, their browser coordinates (<code class="text-primary font-mono">navigator.geolocation</code>) are evaluated by the PHP server using the Haversine spherical distance formula against the classroom location below. Attendance is confirmed only when the distance is strictly within the <strong>Allowed Radius</strong> and GPS accuracy satisfies the threshold.
    </div>
</div>

<!-- Classrooms Table Card -->
<div class="card card-custom overflow-hidden shadow-sm">
    <div class="table-responsive">
        <table class="table-custom mb-0">
            <thead>
                <tr>
                    <th>Classroom Name</th>
                    <th>Building Name</th>
                    <th>GPS Latitude</th>
                    <th>GPS Longitude</th>
                    <th>Allowed Radius</th>
                    <th>Max GPS Accuracy</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="classroomTableBody">
                <tr><td colspan="8" class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2 text-primary"></div>Loading classrooms...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Classroom Modal with Interactive Leaflet Map Picker -->
<div class="modal fade" id="classroomModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="classroomForm" onsubmit="saveClassroom(event)">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="classroomModalTitle">Add Classroom Location</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="room_id" name="id" value="0">
                    
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Classroom Name / Room Number *</label>
                            <input type="text" class="form-control" name="classroom_name" id="classroom_name" placeholder="e.g. CSE Lab 1 or LH-101" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Building Name *</label>
                            <input type="text" class="form-control" name="building_name" id="building_name" placeholder="e.g. Turing Academic Block" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Latitude *</label>
                            <input type="number" step="0.00000001" class="form-control font-mono" name="latitude" id="latitude" placeholder="12.97159870" onchange="updateModalMap()" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Longitude *</label>
                            <input type="number" step="0.00000001" class="form-control font-mono" name="longitude" id="longitude" placeholder="77.59456270" onchange="updateModalMap()" required>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="button" class="btn btn-outline-primary btn-sm w-100 py-2" onclick="detectAdminLocation()">
                                <i class="bi bi-crosshair2 me-1"></i>Detect My GPS Location
                            </button>
                        </div>
                    </div>

                    <!-- Interactive Map Picker -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold d-flex justify-content-between">
                            <span>Interactive Geo-Fence Perimeter Map (Click to place marker)</span>
                            <span class="text-muted x-small">Click map to set coordinates</span>
                        </label>
                        <div id="modal-map" style="width: 100%; height: 260px; border-radius: 8px;" class="border"></div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Allowed Radius (Meters) *</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="allowed_radius" id="allowed_radius" value="50" min="10" max="500" onchange="updateModalMap()" required>
                                <span class="input-group-text">meters</span>
                            </div>
                            <div class="form-text small text-muted">Geo-fence boundary (e.g. 50m).</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Max GPS Accuracy *</label>
                            <div class="input-group">
                                <input type="number" class="form-control" name="max_gps_accuracy" id="max_gps_accuracy" value="100" min="10" max="500" required>
                                <span class="input-group-text">meters</span>
                            </div>
                            <div class="form-text small text-muted">Rejects signals poorer than this (e.g. 100m).</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Status *</label>
                            <select class="form-select" name="status" id="classroom_status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save Classroom Location</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let classroomData = [];
let modalMap = null;
let modalMarker = null;
let modalCircle = null;

async function loadClassrooms() {
    const res = await EduSync.api('/edu/api/classrooms/list.php');
    if (res.success && Array.isArray(res.data)) {
        classroomData = res.data;
        renderClassroomTable();
    }
}

function renderClassroomTable() {
    const tbody = document.getElementById('classroomTableBody');
    if (!classroomData.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No classrooms configured yet</td></tr>`;
        return;
    }
    tbody.innerHTML = classroomData.map(c => `
        <tr>
            <td class="fw-bold text-dark font-mono">
                <i class="bi bi-door-closed me-1 text-primary"></i>${c.classroom_name || c.room_number}
            </td>
            <td class="text-dark">${c.building_name || c.building}</td>
            <td class="font-mono text-muted small">${c.latitude}</td>
            <td class="font-mono text-muted small">${c.longitude}</td>
            <td><span class="badge bg-primary-subtle text-primary fw-bold"><i class="bi bi-circle me-1"></i>${c.allowed_radius}m</span></td>
            <td><span class="badge bg-secondary-subtle text-secondary font-mono">${c.max_gps_accuracy || 100}m</span></td>
            <td><span class="badge ${c.status === 'active' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${c.status || 'active'}</span></td>
            <td class="text-end">
                <a href="https://maps.google.com/?q=${c.latitude},${c.longitude}" target="_blank" class="btn btn-sm btn-light border p-1 px-2" title="Google Maps"><i class="bi bi-map text-danger"></i></a>
                <button class="btn btn-sm btn-light border p-1 px-2" onclick="editClassroom(${c.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-light border p-1 px-2 text-danger" onclick="deleteClassroom(${c.id})" title="Delete"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    `).join('');
}

function initModalMap() {
    if (modalMap) return;
    const lat = parseFloat(document.getElementById('latitude').value) || 12.97159870;
    const lon = parseFloat(document.getElementById('longitude').value) || 77.59456270;
    const rad = parseInt(document.getElementById('allowed_radius').value) || 50;

    modalMap = L.map('modal-map').setView([lat, lon], 17);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 21,
        attribution: '&copy; OpenStreetMap'
    }).addTo(modalMap);

    modalMarker = L.marker([lat, lon], { draggable: true }).addTo(modalMap);
    modalCircle = L.circle([lat, lon], { radius: rad, color: '#3b82f6', fillColor: '#60a5fa', fillOpacity: 0.2 }).addTo(modalMap);

    modalMarker.on('dragend', function(e) {
        const pt = e.target.getLatLng();
        document.getElementById('latitude').value = pt.lat.toFixed(8);
        document.getElementById('longitude').value = pt.lng.toFixed(8);
        modalCircle.setLatLng(pt);
    });

    modalMap.on('click', function(e) {
        document.getElementById('latitude').value = e.latlng.lat.toFixed(8);
        document.getElementById('longitude').value = e.latlng.lng.toFixed(8);
        modalMarker.setLatLng(e.latlng);
        modalCircle.setLatLng(e.latlng);
    });
}

function updateModalMap() {
    const lat = parseFloat(document.getElementById('latitude').value);
    const lon = parseFloat(document.getElementById('longitude').value);
    const rad = parseInt(document.getElementById('allowed_radius').value) || 50;

    if (!isNaN(lat) && !isNaN(lon) && modalMap) {
        const pos = [lat, lon];
        modalMarker.setLatLng(pos);
        modalCircle.setLatLng(pos);
        modalCircle.setRadius(rad);
        modalMap.setView(pos, 17);
    }
}

function openClassroomModal() {
    document.getElementById('classroomModalTitle').textContent = 'Add Classroom';
    document.getElementById('room_id').value = '0';
    document.getElementById('classroomForm').reset();
    document.getElementById('latitude').value = '12.97159870';
    document.getElementById('longitude').value = '77.59456270';
    document.getElementById('allowed_radius').value = '50';
    document.getElementById('max_gps_accuracy').value = '100';

    setTimeout(() => {
        initModalMap();
        if (modalMap) modalMap.invalidateSize();
        updateModalMap();
    }, 300);
}

function editClassroom(id) {
    const c = classroomData.find(item => item.id == id);
    if (!c) return;

    document.getElementById('classroomModalTitle').textContent = 'Edit Classroom: ' + (c.classroom_name || c.room_number);
    document.getElementById('room_id').value = c.id;
    document.getElementById('classroom_name').value = c.classroom_name || c.room_number;
    document.getElementById('building_name').value = c.building_name || c.building;
    document.getElementById('latitude').value = c.latitude;
    document.getElementById('longitude').value = c.longitude;
    document.getElementById('allowed_radius').value = c.allowed_radius;
    document.getElementById('max_gps_accuracy').value = c.max_gps_accuracy || 100;
    document.getElementById('classroom_status').value = c.status || 'active';

    new bootstrap.Modal(document.getElementById('classroomModal')).show();

    setTimeout(() => {
        initModalMap();
        if (modalMap) modalMap.invalidateSize();
        updateModalMap();
    }, 300);
}

function detectAdminLocation() {
    if (!navigator.geolocation) {
        EduSync.toast('Geolocation not supported by browser', 'warning');
        return;
    }
    navigator.geolocation.getCurrentPosition(
        pos => {
            document.getElementById('latitude').value = pos.coords.latitude.toFixed(8);
            document.getElementById('longitude').value = pos.coords.longitude.toFixed(8);
            updateModalMap();
            EduSync.toast(`Location detected with accuracy ${Math.round(pos.coords.accuracy)}m`, 'success');
        },
        err => {
            EduSync.toast('Could not detect location: ' + err.message, 'danger');
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
}

async function saveClassroom(e) {
    e.preventDefault();
    const form = document.getElementById('classroomForm');
    const formData = new FormData(form);

    const res = await EduSync.api('/edu/api/classrooms/index.php', 'POST', formData);
    if (res.success) {
        EduSync.toast(res.message, 'success');
        bootstrap.Modal.getInstance(document.getElementById('classroomModal')).hide();
        loadClassrooms();
    } else {
        EduSync.toast(res.message || 'Error saving classroom', 'danger');
    }
}

async function deleteClassroom(id) {
    if (!confirm('Are you sure you want to delete this classroom?')) return;
    const res = await EduSync.api(`/edu/api/classrooms/index.php?id=${id}`, 'DELETE');
    if (res.success) {
        EduSync.toast(res.message, 'success');
        loadClassrooms();
    } else {
        EduSync.toast(res.message || 'Error deleting classroom', 'danger');
    }
}

document.addEventListener('DOMContentLoaded', loadClassrooms);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
