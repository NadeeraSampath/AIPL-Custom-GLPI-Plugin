<?php
// 1. ENABLE ERROR REPORTING
ini_set('display_errors', 0); 
error_reporting(E_ALL);

include ("../../../inc/includes.php");

// 2. HANDLE AJAX SAVE REQUEST (SELF-POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Disable HTML output, force JSON
    header('Content-Type: application/json');

    try {
        // --- STEP A: Validate Input ---
        $raw_input = file_get_contents('php://input');
        if (!$raw_input) throw new Exception("No input data received");

        $input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("JSON Decode Error: " . json_last_error_msg());
        }

        // --- STEP B: Validate Database ---
        global $DB;
        if (!isset($DB) || !$DB) throw new Exception("GLPI Database connection is missing.");

        // --- STEP C: Get Variables ---
        $mode = $input['mode'] ?? '';
        $target_user_id = (int)($input['target_user_id'] ?? 0);
        $target_loc_id = (int)($input['target_loc_id'] ?? 0);
        $assets = $input['assets'] ?? [];

        if (empty($assets)) throw new Exception("Assets list is empty. Nothing to save.");

        // --- STEP D: Set Values ---
        if ($mode === 'handover') {
            $new_loc = $target_loc_id;
            $new_user = $target_user_id;
        } else {
            $new_loc = 23; // Fixed IT Location ID
            $new_user = 0; // 0 = No User
        }

        // --- STEP E: Update Database (THE FIX) ---
        $success = true;
        $errors = [];
        
        $table_map = [
            'Computer' => 'glpi_computers',
            'Laptop' => 'glpi_computers',
            'Monitor' => 'glpi_monitors',
            'NetworkEquipment' => 'glpi_networkequipments',
            'Printer' => 'glpi_printers',
            'Peripheral' => 'glpi_peripherals'
        ];

        foreach ($assets as $asset) {
            $type = $asset['type'];
            $id = (int)$asset['id'];

            if (isset($table_map[$type])) {
                $table = $table_map[$type];
                
                // *** THE FIX: Use GLPI Standard Update Method ***
                // This bypasses the "Direct queries not allowed" error
                $result = $DB->update(
                    $table,
                    [
                        'locations_id' => $new_loc,
                        'users_id'     => $new_user
                    ],
                    [
                        'id' => $id
                    ]
                );

                if (!$result) {
                    $success = false;
                    $errors[] = "Failed to update ID $id in $table (GLPI internal error)";
                }
            } else {
                $errors[] = "Unknown asset type: $type";
            }
        }

        // Return Success
        echo json_encode(['success' => $success, 'errors' => $errors]);

    } catch (Throwable $e) {
        // --- CATCH CRITICAL ERRORS ---
        http_response_code(200); 
        echo json_encode([
            'success' => false,
            'errors' => ['CRITICAL PHP ERROR: ' . $e->getMessage()]
        ]);
    }
    exit; // Stop script here
}


// 2. Standard Page Loading (If not POST)
Session::checkLoginUser();


// --- 3. UNIVERSAL TOKEN GENERATOR ---
$csrf_token = '';
if (method_exists('Session', 'getNewCRT')) {
    $csrf_token = Session::getNewCRT();
} elseif (method_exists('Session', 'getNewCsrfToken')) {
    $csrf_token = Session::getNewCsrfToken();
} elseif (method_exists('Html', 'getNewCsrfToken')) {
    $csrf_token = Html::getNewCsrfToken();
} else {
    // Last resort: manually grab it from the session
    $csrf_token = $_SESSION['glpicsrf_token'] ?? '';
}

// --- 1. GET LOGGED IN USER DATA (DYNAMIC IT ADMIN) ---
$current_user_id = Session::getLoginUserID();
$user = new User();
$user->getFromDB($current_user_id);
$it_user_name = $user->fields['realname'] . " " . $user->fields['firstname'];
$it_user_epf = $user->fields['name']; // Assuming Name is EPF
$it_user_dept = $user->fields['registration_number']; // Assuming Reg# is Dept

// --- 2. GET LOCATION ID 23 DATA (HEAD OFFICE IT) ---
$location = new Location();
$it_building = ""; $it_floor = ""; $it_room = "";
if ($location->getFromDB(23)) {
    $it_building = $location->fields['building'];
    $it_floor = $location->fields['state']; // Assuming state is used for Floor
    $it_room = $location->fields['room'];
}

// Define plugin web path
global $CFG_GLPI;
$plugin_web_dir = $CFG_GLPI["root_doc"] . "/plugins/transferform";

Html::header("Transfer Form", $_SERVER['PHP_SELF'], "assets", "transferform");
?>

<style>
    /* SCREEN CONFIGURATION */
    body { background: #525659; font-family: "Times New Roman", Times, serif; }
    .a4-page {
        background: white;  
        width: 210mm; 
        min-height: 297mm; 
        padding: 10mm 15mm; 
        margin: 20px auto;
        box-shadow: 0 0 10px rgba(0,0,0,0.5); 
        position: relative; 
        color: #000; 
        box-sizing: border-box;                  /*This is usable to print settings*/
    }

    .hidden { display: none !important; }

    /* CONTROLS (Top Right) */
    .controls-bar {
        position: fixed; top: 80px; right: 50px; z-index: 9999;
        display: flex; gap: 10px; background: rgba(255,255,255,0.9);
        padding: 5px 15px; border-radius: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    }
    .mini-btn {
        width: 35px; height: 35px; border-radius: 50%; border: none; cursor: pointer;
        display: flex; align-items: center; justify-content: center; 
        font-size: 16px; color: white; transition: transform 0.2s;
    }
    .mini-btn:hover { transform: scale(1.1); }
    .btn-view { background: #17a2b8; }
    .btn-sync { background: #28a745; }
    .btn-save { background: #ffc107; color: #000; }
    .btn-refresh { background: #c7410dff; }
    .btn-print { background: #352cb1ff; }


    /* --- PRINT CONFIGURATION (The Fix) --- */
    @page { 
        size: A4; 
        margin: 0; /* Let the body handle margins */
    }


    @media print {
        /*html, body { width: 210mm; height: 297mm; }                                               310 is use less*/
        /* 1. Reset Body to allow auto-height */
        html, body { 
            width: 100%; 
            height: auto !important;
            margin: 0 !important; 
            padding: 0 !important; 
            /*background: white; */
        }

        /* 2. Hide ALL GLPI Interface Elements */
        .controls-bar, 
        .glpi-header, 
        .glpi-footer, 
        #header, 
        #footer, 
        .navigation, 
        .breadcrumbs { 
            display: none !important; 
        }

        /*body { background: white; margin: 0; padding: 0; }*/

        /*.a4-page {
            page-break-after: always;
            position: relative;
        }*/

        /* 3. Configure the Page Container */
        .a4-page {
            box-shadow: none; 
            margin: 0 auto; 
            padding: 10mm 15mm; /* Keep your internal padding */
            width: 100%; 
            height: auto !important; /* Allow it to shrink/grow */
            min-height: 0 !important; /* Remove min-height constraint */
            page-break-after: auto !important; /* STOP forcing new pages */
            overflow: visible;
        }    

        /* 4. Ensure hidden forms do not print */
        .hidden {
            display: none !important;
        }

        /* 5. Hide the extra container backgrounds GLPI might add */
        #page, #page-content {
            margin: 0 !important;
            padding: 0 !important;
            border: none !important;
            background: white !important;
        }
    }


    .text-border-backcolor {  
        border: 1px solid #000;
        background-color: #cccccc;
        width: 100%;
        padding: 4px 8px;            /* top/bottom | left/right */
        box-sizing: border-box;
    }

    /* TABLES & TYPOGRAPHY */
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10pt; table-layout: fixed; }
    th, td { padding: 3px 5px; vertical-align: middle; word-wrap: break-word; overflow-wrap: break-word; }
    .bordered-table th, .bordered-table td { border: 1px solid #000; }
    .items-table th { background: #e6e6e6; text-align: center; font-weight: bold; }                             /*Item table heading - usable*/
    .usertabledata {background: #e6e6e6; }
    .bordered-table td { font-size: 14px; }
    .items-table td { font-size: 13px; }
    
    input[type="text"], input[type="date"], select {
        border: none; background: transparent; font-family: inherit; font-size: inherit; width: 100%; outline: none; padding: 0 !important;      /*usable -  remove input padding*/
    }
    
    /* Only show Notes border */
    .notes-box { width: 100%; height: 120px; border: 2px solid #000; font-family: inherit; padding: 5px; font-size: 12pt; /*resize: none;*/  }             /*resize text area remarks - usable*/

    /* Fix Asset Form Specifics (Smaller Font) */
    .text-border-backcolor { border: 1px solid #000; background-color: #cccccc; width: 100%; padding: 4px 8px; box-sizing: border-box; }
    .fa-content { font-size: 10pt; }
    .fa-content-2 { font-size: 9pt; }
    .field-label { font-weight: bold; }
    .fa-section-header { text-decoration: underline; font-weight: bold; margin-bottom: 2px; font-size: 12pt; }
    .dotted-line { border-bottom: 1px dotted #000000ff; display: inline-block; width: 100%; height: 1em; }

    /* Remove Dropdown Arrow on Print for cleaner look */
    select {
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        text-indent: 1px;
        text-overflow: '';
    }

    /* --- INPUTS & SELECTS (The Fix for Double Borders) --- */
    input[type="text"], input[type="date"], select {
        border: 0 !important;             /* Force removal of border */
        border-color: transparent !important;
        background: transparent !important; 
        font-family: inherit; 
        font-size: inherit; 
        width: 100%; 
        outline: none !important;         /* Remove blue selection glow */
        padding: 0 !important;
        box-shadow: none !important;      /* Remove 3D shadows */
        border-radius: 0 !important;
    }

    /* Remove default styling for Selects to kill the native border */
    select {
        border: none !important;
        outline: none !important;
        box-shadow: none !important;
        background-color: transparent;
    }

    .fa-content td {padding: 1px;}

</style>


<div class="controls-bar">
    <button type="button" onclick="toggleFixAsset()" class="mini-btn btn-view" title="View Fix Asset Form"><i class="fas fa-eye"></i></button>
    <button type="button" onclick="syncForms()" class="mini-btn btn-sync" title="Sync Data"><i class="fas fa-sync"></i></button>
    <button type="button" onclick="printPage()" class="mini-btn btn-print" title="Print Page"><i class="fas fa-print"></i></button>
    <button type="button" onclick="saveChanges()" class="mini-btn btn-save" title="Save Changes"><i class="fas fa-save"></i></button>
    <button type="button" onclick="refreshPage()" class="mini-btn btn-refresh" title="Refresh Page"><i class="fas fa-redo"></i></button>
</div>

<div id="it-asset-form" class="a4-page">
    <h3 style="text-align:center; font-weight:bold; margin:0;">ANALYTICAL INSTRUMENTS (PVT) LTD</h3>
    <h2 id="form-title" onclick="toggleTransferMode()" style="text-align:center; text-decoration:underline; font-weight:bold; cursor:pointer;">IT Asset Handover Form</h2>
    <p style="text-align:center; font-style:italic; font-size:10pt; margin-bottom:15px;">To be filled in at the time of taking/handing over the company belongings from/to recruitments.</p>
    
    <div style="font-weight:bold; margin-top:35px;">
        USER INFORMATION 
    </div>
    <table class="bordered-table">
        <!--<tr><td colspan="4" style="background:#ffffff; font-weight:bold; border: none;">USER INFORMATION</td></tr>-->
        <tr>
            <td width="16%" class = "usertabledata">Name</td><td width="84%"><span id="user_name"></span></td>                                      
        </tr>
        <tr>
            <td class = "usertabledata">EPF Number</td><td><input type="text" id="user_epf" placeholder="Type EPF..." onblur="fetchUserData()" style="font-weight:normal;"></td>
        </tr>
        <tr>
            <td class = "usertabledata">Designation</td><td><span id="user_designation"></span></td>
        </tr>
        <tr>
            <td class = "usertabledata">Department</td><td><span id="user_department"></span></td>
        </tr>
    </table>

    <div style="font-weight:bold; margin-top:25px;">
        ISSUED ITEMS <i class="fas fa-plus-circle" onclick="addAssetRow()" style="cursor:pointer; color:#cccccc;"></i>
    </div>
    <table class="bordered-table items-table">
        <thead>
            <tr>
                <th width="4%">#</th>
                <th width="12%">Type</th>
                <th width="30%">Description</th>
                <th width="20%">S/N</th>
                <th width="10%">GLPI ID</th>
                <th width="24%">FA ID</th>
            </tr>
        </thead>
        <tbody id="asset-rows-container"></tbody>
    </table>

    <div style="display:flex; gap:35px; margin:25px 0; font-size:11pt;">
        <label><input type="checkbox"> Charger</label>
        <label><input type="checkbox"> Bag</label>
        <label><input type="checkbox"> Wired Mouse</label>
        <label><input type="checkbox"> Wireless Mouse</label>
        <label><input type="checkbox"> In Good Condition</label>
    </div>

    <div style="font-size:11pt;">
        Notes:<br><textarea class="notes-box" style = "border: 1px solid #000000;"></textarea>
    </div>

    <div style="margin-top:25px; display:flex; font-size:11pt;">
        <div style="flex:1;">Transfer Date: <input type="date" id="transfer_date" style="width:100px;"></div>
        <div style="flex:1; text-align:right;">
            Transfer Type: 
            <select id="transfer_type" onchange="toggleTillDate()" style="width:100px; font-weight: normal;">
                <option class="removeshadowborder" style="font-size:11pt;" value="Temporary">Temporary</option>
                <option style="font-size:11pt;" value="Permanent">Permanent</option>
            </select>
            <span id="till_date_wrapper" style="margin-left:5px;">Till: <input type="date" id="till_date" style="width:100px;"></span>
        </div>
    </div>

    <table class="bordered-table" style="margin-top:25px;">
        <thead>
            <tr>
                <th width="33%" style="margin-top:40px; text-align:center;">APPROVER</th>
                <th width="33%" style="margin-top:40px; text-align:center;">ISSUER</th>
                <th width="33%" style="margin-top:40px; text-align:center;">RECEIVER</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="height:80px; vertical-align:top;" id="box-approver"></td>
                <td style="height:80px; vertical-align:top;">
                    <div id="txt-issuer"></div>
                    <div style="margin-top:40px; text-align:center; font-weight:bold;" id="sig-issuer"></div>
                </td>
                <td style="height:80px; vertical-align:top;">
                    <div id="txt-receiver"></div>
                    <div style="margin-top:40px; text-align:center; font-weight:bold;" id="sig-receiver"></div>
                </td>
            </tr>
        </tbody>
    </table>

    <div style="margin-top:25px; font-size:11pt;">
        <p style="white-space: pre;">Verification on FA transfer from Finance:      <input type="checkbox"> </P>
        <p style="margin-top:10px; white-space: pre;">                          ERP System updated by: ......................................................                    Date: .................................</p>
    </div>
</div>






<!--Fixed asset transfer form-->
<div id="fix-asset-form" class="a4-page hidden fa-content">
    <h3 style="text-align:center; font-weight:bold; margin:0;">ANALYTICAL INSTRUMENTS (PRIVATE) LIMITED</h3>
    <h2 style="text-align:center; font-weight:bold; font-size:12pt; text-decoration:none;">Fixed Asset Transfer / Dispose Form</h2>
    <div style="text-align:center; font-size:8pt; margin-bottom:10px;">THIS FORM IS TO BE USED WHEN A FIXED ASSET IS MOVED OR DISPOSED</div>

    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:5px; margin-bottom:5px; margin-bottom:10px;">
        <div><span class="field-label">Date of Request:</span> <span id="fa_date"></span></div>
        <br>
        <div><span class="field-label">Fixed Asset Number:</span> <span id="fa_otherserial_1"></span></div>
        <div><span class="field-label">S/N:</span> <span id="fa_serial_1"></span></div>
        <div><span class="field-label">Item Description:</span> <span id="fa_model_1"></span></div>
        <div><span class="field-label">IT Asset ID:</span> <span id="fa_glpi_1"></span></div>
    </div>

    <div style="border-top:1px solid #000; padding-top:5px; margin-bottom:5px;">
        <div class="fa-section-header">Current User/Location</div>
        <table style="width:100%; margin:0;">
            <tr>
                <td width="33%">Building: <span id="cur_building"></span></td>
                <td width="33%">Floor: <span id="cur_floor"></span></td>
                <td width="33%">Room: <span id="cur_room"></span></td>
            </tr>
            <tr>
                <td colspan="2">Present User: <span id="cur_user_name"></span></td>
                <td>EPF: <span id="cur_epf"></span></td>
            </tr>
            <tr><td colspan="3">Department: <span id="cur_dept"></span></td></tr>
        </table>
        <div style="margin-top:12px;"><strong>Formerly responsible for item: Issued By .......................................  Issues On: ......../........ /...............</strong></div>
        <!--<div>Issues On: ...../...../..........</div>-->
    </div>

    <div style="border-top:1px solid #000; padding-top:5px; margin-bottom:5px;">
        <div class="fa-section-header">New User/Location</div>
        <table style="width:100%; margin:0;">
            <tr>
                <td width="33%">Building: <span id="new_building"></span></td>
                <td width="33%">Floor: <span id="new_floor"></span></td>
                <td width="33%">Room: <span id="new_room"></span></td>
            </tr>
            <tr>
                <td colspan="2">New User: <span id="new_user_name"></span></td>
                <td>EPF: <span id="new_epf"></span></td>
            </tr>
            <tr><td colspan="3">Department: <span id="new_dept"></span></td></tr>
        </table>
        <div style="margin-top:12px;"><strong>Newly responsible for item: Received By: .......................................  Received On: ......../........ /...............</strong></div>
        <!--<div>Received On: ...../...../..........</div>-->
    </div>

    <div style="border-top:1px solid #000; padding-top:5px;">
        <span class="field-label">Transfer Type?</span>
        <!--<label style="margin-left:10px;"><input type="checkbox" id="fa_chk_perm"> Permanent</label>-->
        <div style="margin-top:2px;">
            <label><input type="checkbox" id="fa_chk_perm"> Permanent</label>
            <label style="margin-left: 50px;"><input type="checkbox" id="fa_chk_temp"> Temporary (Less than one month); If temporary expected return date: <span id="fa_return_date"></span></label>
        </div>
    </div>

    <div style="margin-top:5px; border-top:1px solid #000;">
        <span class="field-label">Item was (Check One):</span><br>
        <label>(&nbsp;<label onclick="this.style.display = (this.style.display === 'none' ? 'inline' : 'none');">X</label>&nbsp;) Transferred</label><label style="margin-left:15px;">(&nbsp;&nbsp;) Disposed</label><label style="margin-left:15px;">(&nbsp;&nbsp;) Stolen</label><label style="margin-left:15px;">(&nbsp;&nbsp;) Lost</label><label style="margin-left:15px;">(&nbsp;&nbsp;) Scrapped</label><label style="margin-left:15px;">(&nbsp;&nbsp;) Cannibalization for Parts</label><label style="margin-left:15px;">(&nbsp;&nbsp;) Other</label>
    </div>

    <div style="margin-top:5px;">
        Remarks: 
    </div>

    <div style="margin-top:10px; line-height:1.8; border-top:1px solid #000;">
        <div style="display:flex; justify-content:space-between; margin-top:15px">
            <span><strong>Requested by:</strong> Name: .............................................</span>
            <span>Signature: ..............................</span>
            <span>Date: ..............................</span>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span><strong>Approval:</strong> Head of  the Department: .....................................................</span>
            <span>Date: ..............................</span>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span style="margin-left: 62px;">Head of IT/ Head of Admin: ...............................................</span>
            <span>Date: ..............................</span>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span style="margin-left: 62px;">Vice President-Finance (If Disposal): .................................</span>
            <span>Date: ..............................</span>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span style="margin-left: 62px;">Director (If Disposal): .........................................................</span>
            <span>Date: ..............................</span>
        </div>
    </div>

    <i>

    <div class = "text-border-backcolor" style="margin-top:10px;">
        <strong>Finance Use Only</strong>
    </div>

    <div class = ".fa-content-2" style="padding:5px 10px; margin-top:2px;">
        On Disposal<br>
        <p style="margin-left: 50px; margin-bottom: 0;">Original Cost:<br> Net book Value:<br>Gain/Loss:</p>
        FA System / ERP updated [&nbsp;&nbsp;&nbsp;]<br>
        <p style="margin-left: 50px; margin-bottom: 0;">Name: .........................................................&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Signature: .....................................&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; Date: .................</p>
    </div>

    <div class = "text-border-backcolor">
        <strong>Information Technology Department Use (Only if applicable)</strong>
    </div>

    <div class = ".fa-content-2" style="padding:5px 10px; ; margin-top:2px;">
        Sensitive data removed [&nbsp;&nbsp;&nbsp;]<br> 
        IT System updated [&nbsp;&nbsp;&nbsp;]<br>
        <p style="margin-left: 50px; margin-bottom: 0;">Name: .........................................................&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Signature: .....................................&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; Date: .................</p>
    </div>

    </i>
    
    <div style="font-size:7pt; text-align:center; border-top:2px solid #000; font-weight:bold">
        <p style="margin-top:5px;">Analytical Instruments Group - Corporate Services Division/Finance Dept.<br>
        AI/FI/FM/FA/10/Rev: 04, Rev. Date: 12/02/2024</p>
    </div>
</div>






<script>
    var rowCount = 0;
    var isHandover = true;
    var userData = {};

    // --- ADD THIS LINE FOR SEcurity Token---
    var CSRF_TOKEN = "<?php echo $csrf_token; ?>";    
    
    // PHP-injected Dynamic IT User Data
    const IT_USER = {
        name: "<?php echo $it_user_name; ?>",
        epf: "<?php echo $it_user_epf; ?>",
        dept: "<?php echo $it_user_dept; ?>",
        building: "<?php echo $it_building; ?>",
        floor: "<?php echo $it_floor; ?>",
        room: "<?php echo $it_room; ?>"
    };

    document.addEventListener('DOMContentLoaded', function() {
        const dateInput = document.getElementById('transfer_date');
        if(dateInput) dateInput.valueAsDate = new Date();
        addAssetRow();
        updateModeUI();
    });

    function refreshPage() {
        window.location.href = window.location.pathname + '?_=' + new Date().getTime();
        /*window.location.reload(true);*/
    }

    function printPage() {
        window.print();
    }

    function toggleFixAsset() {
        document.getElementById('fix-asset-form').classList.toggle('hidden');
    }

    function toggleTransferMode() {
        isHandover = !isHandover;
        updateModeUI();
        syncForms();
    }

    function updateModeUI() {
        const title = document.getElementById('form-title');
        const boxApprover = document.getElementById('box-approver');
        const txtIssuer = document.getElementById('txt-issuer');
        const txtReceiver = document.getElementById('txt-receiver');
        const sigIssuer = document.getElementById('sig-issuer');
        const sigReceiver = document.getElementById('sig-receiver');

        if (isHandover) {
            title.innerText = "IT Asset Handover Form";
            title.style.color = "#000";
            
            // Handover Logic
            boxApprover.innerText = ""; // Empty as requested
            
            // Logic: IT GIVES TO USER
            // "Above items were issued to the user" -> ISSUER Section
            txtIssuer.innerHTML = "Above items were issued for "+userData.fullname+".";
            sigIssuer.innerText = IT_USER.name; // IT signs Issuer

            txtReceiver.innerText = "I received above explained items from the IT Department.";
            sigReceiver.innerText = userData.fullname || ""; // User signs Receiver

        } else {
            title.innerText = "IT Asset Receiving Form";
            title.style.color = "#000";

            // Receiving Logic
            boxApprover.innerText = "";
            
            // Logic: USER GIVES TO IT
            // "I handed over above items to the IT Department" -> ISSUER Section
            txtIssuer.innerText = "I handed over above items to the IT Department.";
            sigIssuer.innerText = userData.fullname || ""; // User signs Issuer
            
            // "Above explained items were received to the IT department" -> RECEIVER Section
            txtReceiver.innerText = "Above explained items were received to the IT department.";
            sigReceiver.innerText = IT_USER.name; // IT signs Receiver
        }
    }

    function toggleTillDate() {
        const type = document.getElementById('transfer_type').value;
        document.getElementById('till_date_wrapper').style.display = (type === 'Temporary') ? 'inline' : 'none';
    }

    function addAssetRow() {
        rowCount++;
        const tbody = document.getElementById('asset-rows-container');
        const tr = document.createElement('tr');
        tr.id = `row_${rowCount}`;
        tr.innerHTML = `
            <td>${rowCount}</td>
            <td>
                <select id="type_${rowCount}" onchange="searchAsset(${rowCount})">
                    <option value="Computer">Computer</option>
                    <option value="Laptop">Laptop</option>
                    <option value="Monitor">Monitor</option>
                    <option value="NetworkEquipment">Net Device</option>
                    <option value="Printer">Printer</option>
                    <option value="Peripherals">Preripherals</option>
                </select>
            </td>
            <td><span id="desc_${rowCount}"></span></td>
            <td><input type="text" id="serial_${rowCount}" placeholder="S/N" onblur="searchAsset(${rowCount})"></td>
            <td>
                <input type="text" id="glpi_id_${rowCount}" placeholder="ID" onblur="searchAsset(${rowCount})">
                <input type="hidden" id="real_asset_id_${rowCount}">
            </td>
            <td><span id="fa_id_span_${rowCount}"></span></td>
        `;
        tbody.appendChild(tr);
    }

    function fetchUserData() {
        const epf = document.getElementById('user_epf').value;
        if(!epf) return;
        fetch('../ajax/get_user.php?epf=' + epf)
        .then(res => res.json())
        .then(data => {
            if(data.found) {
                userData = data;
                document.getElementById('user_name').innerText = data.fullname;
                document.getElementById('user_designation').innerText = data.designation;
                document.getElementById('user_department').innerText = data.department;
                updateModeUI();
                syncForms();
            } else { alert('User not found'); }
        });
    }

    function searchAsset(rowId) {
        const type = document.getElementById(`type_${rowId}`).value;
        const glpi_input = document.getElementById(`glpi_id_${rowId}`).value;
        const serial_input = document.getElementById(`serial_${rowId}`).value;
        
        // Use whichever input is not empty
        const input = glpi_input || serial_input;
        if(!input) return;

        fetch(`../ajax/get_asset.php?type=${type}&input=${input}`)
        .then(res => res.json())
        .then(data => {
            if(data.found) {
                document.getElementById(`desc_${rowId}`).innerText = data.model;
                document.getElementById(`serial_${rowId}`).value = data.serial;
                document.getElementById(`glpi_id_${rowId}`).value = data.name;
                document.getElementById(`fa_id_span_${rowId}`).innerText = data.otherserial;
                document.getElementById(`real_asset_id_${rowId}`).value = data.id;

                if(rowId === 1) {
                    document.getElementById('fa_otherserial_1').innerText = data.otherserial;
                    document.getElementById('fa_model_1').innerText = data.model;
                    document.getElementById('fa_serial_1').innerText = data.serial;
                    document.getElementById('fa_glpi_1').innerText = data.name;
                }
            }
        });
    }

    function syncForms() {
        document.getElementById('fa_date').innerText = document.getElementById('transfer_date').value;
        const type = document.getElementById('transfer_type').value;
        document.getElementById('fa_chk_perm').checked = (type === 'Permanent');
        document.getElementById('fa_chk_temp').checked = (type === 'Temporary');
        if(type === 'Temporary') document.getElementById('fa_return_date').innerText = document.getElementById('till_date').value;

        const targetUser = {
            name: userData.fullname || "", epf: document.getElementById('user_epf').value || "",
            dept: userData.department || "",
            building: userData.building || "", floor: userData.floor || "", room: userData.room || ""
        };

        if (isHandover) {
            fillLoc('cur', IT_USER);
            fillLoc('new', targetUser);
        } else {
            fillLoc('cur', targetUser);
            fillLoc('new', IT_USER);
        }
    }

    function fillLoc(prefix, data) {
        document.getElementById(`${prefix}_user_name`).innerText = data.name;
        document.getElementById(`${prefix}_epf`).innerText = data.epf;
        document.getElementById(`${prefix}_dept`).innerText = data.dept;
        document.getElementById(`${prefix}_building`).innerText = data.building;
        document.getElementById(`${prefix}_floor`).innerText = data.floor;
        document.getElementById(`${prefix}_room`).innerText = data.room;
    }

    function saveChanges() {
    if(!confirm("Are you sure you want to update the database?")) return;

    let assets = [];
    for(let i=1; i<=rowCount; i++){
        let idVal = document.getElementById(`real_asset_id_${i}`).value;
        if(idVal) {
            assets.push({
                id: idVal, 
                type: document.getElementById(`type_${i}`).value
            });
        }
    }

    if(assets.length === 0) {
        alert("No assets selected to update!");
        return;
    }

    // DEBUG: Log what we are sending
    console.log("Sending Payload:", JSON.stringify({
        mode: isHandover ? 'handover' : 'receiving',
        target_user_id: userData.id,
        target_loc_id: userData.location_id,
        assets: assets
    }));

    fetch('index.php', {  // <--- CHANGED: Post to self
        method: 'POST',
        // --- UPDATE THE HEADERS SECTION LIKE THIS ---
        headers: {
            'Content-Type': 'application/json',
            //'X-Glpi-Csrf-Token': CSRF_TOKEN // Look Here
            'X-Glpi-Csrf-Token': CSRF_TOKEN, // Keep this!
            'X-Requested-With': 'XMLHttpRequest' // Keep this!
        },
        body: JSON.stringify({
            mode: isHandover ? 'handover' : 'receiving',
            target_user_id: userData.id,
            target_loc_id: userData.location_id,
            assets: assets
        })
    })
    .then(response => {
        // Check if server responded with OK (200)
        if (!response.ok) {
            throw new Error(`Server Error: ${response.status} ${response.statusText}`);
        }
        return response.json();
    })
    .then(data => {
        if(data.success) {
            alert("Database updated successfully!");
            // RELOAD PAGE TO SHOW CHANGES
            window.location.reload();
        } else {
            alert("Error updating database:\n" + JSON.stringify(data.errors));
        }
    })
    .catch(error => {
        // Now this will actually show the error instead of "undefined"
        alert("Error updating database:\n" + JSON.stringify(data.errors));
    });
}



</script>
<?php Html::footer(); ?>