// plugins/transferform/js/script.js

let rowCount = 0;
let isHandover = true; // true = Handover, false = Receiving
let userData = {}; // Stores fetched user data

document.addEventListener('DOMContentLoaded', function() {
    // Set default date
    const dateInput = document.getElementById('transfer_date');
    if(dateInput) {
        dateInput.valueAsDate = new Date();
    }
    addAssetRow(); // Add first row
});

// Toggle Handover / Receiving Mode
function toggleTransferMode() {
    isHandover = !isHandover;
    const title = document.getElementById('form-title');
    const txtApprover = document.getElementById('txt-approver');
    const txtReceiver = document.getElementById('txt-receiver');

    if (isHandover) {
        title.innerText = "IT Asset Handover Form";
        title.style.color = "#0056b3"; // Blue
        txtApprover.innerHTML = `Above items were issued to the above user by me (${CURRENT_USER_NAME}).`;
        txtReceiver.innerHTML = `I received above explained items from the IT Department.`;
    } else {
        title.innerText = "IT Asset Receiving Form";
        title.style.color = "#d9534f"; // Red to indicate change
        txtApprover.innerHTML = `Above items were handed over to the IT department.`;
        txtReceiver.innerHTML = `Above user handed over explained items to the IT department and I (${CURRENT_USER_NAME}) received them.`;
    }
    syncForms();
}

function toggleFixAsset() {
    const form = document.getElementById('fix-asset-form');
    // Using simple display toggle because class toggle might fail if css isn't loaded
    if(form.style.display === "none") {
        form.style.display = "block";
    } else {
        form.style.display = "none";
    }
}

function toggleTillDate() {
    const type = document.getElementById('transfer_type').value;
    const wrapper = document.getElementById('till_date_wrapper');
    wrapper.style.display = (type === 'Temporary') ? 'inline' : 'none';
}

// Add Dynamic Asset Row
function addAssetRow() {
    rowCount++;
    const container = document.getElementById('asset-rows-container');
    const div = document.createElement('div');
    div.className = 'asset-row';
    div.id = `row_${rowCount}`;
    div.style.border = "1px dashed orange"; // Inline style in case CSS fails
    div.style.padding = "5px";
    div.style.marginBottom = "5px";
    div.style.display = "flex";
    div.style.gap = "10px";
    
    div.innerHTML = `
        <strong>${rowCount}</strong>
        <select onchange="fetchAssetData(${rowCount})" id="type_${rowCount}">
            <option value="Computer">Computer</option>
            <option value="Laptop">Laptop</option>
            <option value="Monitor">Monitor</option>
            <option value="NetworkEquipment">Network Device</option>
            <option value="Printer">Printer</option>
            <option value="Peripheral">Peripheral</option>
        </select>
        <input type="text" placeholder="GLPI ID" id="glpi_id_${rowCount}" class="no-border-input" style="width:80px; border:none; border-bottom:1px dotted #000;" onblur="fetchAssetData(${rowCount})">
        <input type="text" placeholder="S/N" id="serial_${rowCount}" class="no-border-input" style="width:100px; border:none; border-bottom:1px dotted #000;" onblur="fetchAssetData(${rowCount})">
        <span id="desc_${rowCount}" style="font-size:12px; color:#555; font-weight:bold;"></span>
        <input type="hidden" id="real_asset_id_${rowCount}">
    `;
    container.appendChild(div);
}

// AJAX: Fetch User Data by EPF
function fetchUserData() {
    const epf = document.getElementById('user_epf').value;
    if(!epf) return;

    // FIX: Use PLUGIN_WEB_DIR
    fetch(`${PLUGIN_WEB_DIR}/ajax/get_user.php?epf=${epf}`)
    .then(response => response.json())
    .then(data => {
        if(data.found) {
            userData = data;
            document.getElementById('user_name').innerText = data.fullname;
            document.getElementById('user_designation').innerText = data.designation;
            document.getElementById('user_department').innerText = data.department;
            syncForms();
        } else {
            alert('User not found!');
        }
    })
    .catch(error => console.error('Error fetching user:', error));
}

// AJAX: Fetch Asset Data
function fetchAssetData(rowId) {
    const type = document.getElementById(`type_${rowId}`).value;
    const glpi_name = document.getElementById(`glpi_id_${rowId}`).value;
    const serial = document.getElementById(`serial_${rowId}`).value;

    if(!glpi_name && !serial) return;

    // FIX: Use PLUGIN_WEB_DIR
    fetch(`${PLUGIN_WEB_DIR}/ajax/get_asset.php?type=${type}&name=${glpi_name}&serial=${serial}`)
    .then(response => response.json())
    .then(data => {
        if(data.found) {
            document.getElementById(`desc_${rowId}`).innerText = `${data.model} (${data.otherserial})`;
            document.getElementById(`real_asset_id_${rowId}`).value = data.id;
            
            if(!glpi_name) document.getElementById(`glpi_id_${rowId}`).value = data.name;
            if(!serial) document.getElementById(`serial_${rowId}`).value = data.serial;

            if(rowId === 1) {
                document.getElementById('fa_otherserial_1').innerText = data.otherserial;
                document.getElementById('fa_model_1').innerText = data.model;
            }
        }
    })
    .catch(error => console.error('Error fetching asset:', error));
}

// Sync Data between Forms
function syncForms() {
    const dateVal = document.getElementById('transfer_date').value;
    document.getElementById('fa_date').innerText = dateVal;

    const type = document.getElementById('transfer_type').value;
    document.getElementById('fa_chk_perm').checked = (type === 'Permanent');
    document.getElementById('fa_chk_temp').checked = (type === 'Temporary');
    
    if(type === 'Temporary') {
        document.getElementById('fa_return_date').innerText = document.getElementById('till_date').value;
    } else {
        document.getElementById('fa_return_date').innerText = "";
    }

    const loggedUserLoc = {
        name: CURRENT_USER_NAME,
        epf: "IT-ADMIN",
        building: "IT Dept",
        floor: "N/A",
        room: "Server Room"
    };

    const targetUserLoc = {
        name: userData.fullname || "",
        epf: document.getElementById('user_epf').value || "",
        building: userData.building || "",
        floor: userData.floor || "",
        room: userData.room || ""
    };

    if (isHandover) {
        fillLocData('cur', loggedUserLoc);
        fillLocData('new', targetUserLoc);
    } else {
        fillLocData('cur', targetUserLoc);
        fillLocData('new', loggedUserLoc);
    }
}

function fillLocData(prefix, data) {
    const set = (id, val) => document.getElementById(id).innerText = val;
    set(`${prefix}_user_name`, data.name);
    set(`${prefix}_epf`, data.epf);
    set(`${prefix}_building`, data.building);
    set(`${prefix}_floor`, data.floor);
    set(`${prefix}_room`, data.room);
}

// Save Changes
function saveChanges() {
    if(!confirm("Need to save changes? No / Yes")) return;

    let payload = {
        mode: isHandover ? 'handover' : 'receiving',
        target_user_id: userData.id,
        target_loc_id: userData.location_id,
        assets: []
    };

    for(let i=1; i<=rowCount; i++) {
        const idElem = document.getElementById(`real_asset_id_${i}`);
        if(idElem && idElem.value) {
            payload.assets.push({
                id: idElem.value, 
                type: document.getElementById(`type_${i}`).value
            });
        }
    }

    // FIX: Use PLUGIN_WEB_DIR
    fetch(`${PLUGIN_WEB_DIR}/ajax/save_transfer.php`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .then(data => {
        if(data.success) {
            alert("Database updated successfully!");
        } else {
            alert("Error updating database.");
        }
    })
    .catch(error => {
        console.error('Save error:', error);
        alert("Error saving data. Check console.");
    });
}