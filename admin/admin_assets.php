<style>
    :root {
        --corp-dark: #0b132b;
        --corp-navy: #1c2541;
        --corp-accent: #f59e0b;
        --corp-bg: #f4f6f9;
        --corp-border: #e2e8f0;
        --corp-text: #0f172a;
        --corp-muted: #64748b;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', sans-serif; }
    body { background: var(--corp-bg); color: var(--corp-text); display: flex; min-height: 100vh; }

    /* Sidebar */
    .corp-sidebar {
        width: 260px; background: var(--corp-dark); color: #ffffff;
        display: flex; flex-direction: column; flex-shrink: 0;
        position: fixed; top: 0; left: 0; bottom: 0; z-index: 100;
    }
    .sb-brand { padding: 22px 20px; border-bottom: 1px solid rgba(255,255,255,0.08); display: flex; align-items: center; gap: 12px; }
    .sb-brand img { height: 32px; background: #fff; padding: 3px 6px; border-radius: 6px; }
    .sb-brand strong { font-size: 1.05rem; letter-spacing: 0.4px; display: block; }
    .sb-brand span { font-size: 0.68rem; color: var(--corp-accent); text-transform: uppercase; font-weight: 800; letter-spacing: 1px; }
    .sb-menu { padding: 18px 12px; flex: 1; display: flex; flex-direction: column; gap: 6px; }
    .sb-item {
        display: flex; align-items: center; justify-content: space-between;
        padding: 12px 14px; border-radius: 10px; color: #cbd5e1;
        text-decoration: none; font-size: 0.88rem; font-weight: 600;
        transition: all 0.2s; cursor: pointer; border: none; background: transparent; width: 100%; text-align: left;
    }
    .sb-item:hover { background: rgba(255,255,255,0.06); color: #ffffff; }
    .sb-item.active { background: var(--corp-navy); color: #ffffff; border-left: 4px solid var(--corp-accent); }
    .sb-badge { background: #dc2626; color: #fff; font-size: 0.68rem; font-weight: 800; padding: 2px 7px; border-radius: 50px; }
    .sb-footer { padding: 16px 20px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 0.8rem; }
    .sb-footer a { color: #fca5a5; text-decoration: none; font-weight: 700; display: inline-block; margin-top: 8px; }

    /* Main Content */
    .corp-main { flex: 1; margin-left: 260px; display: flex; flex-direction: column; min-width: 0; }
    .corp-topbar {
        background: #ffffff; height: 68px; padding: 0 32px;
        border-bottom: 1px solid var(--corp-border);
        display: flex; align-items: center; justify-content: space-between;
        position: sticky; top: 0; z-index: 50;
    }
    .corp-topbar h1 { font-size: 1.15rem; font-weight: 800; color: var(--corp-dark); }
    .corp-topbar-right { display: flex; align-items: center; gap: 12px; font-size: 0.84rem; }
    .btn-public { padding: 7px 13px; border: 1px solid #cbd5e1; border-radius: 7px; color: var(--corp-text); text-decoration: none; font-weight: 600; }
    .corp-workspace { padding: 28px 32px 60px; }
    .pane { display: none; }
    .pane.active { display: block; }

    /* Sub-tabs */
    .subtab-bar { display: flex; gap: 8px; margin-bottom: 22px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
    .subtab-btn { padding: 8px 16px; border-radius: 8px; border: 1px solid transparent; background: transparent; color: var(--corp-muted); font-weight: 700; font-size: 0.84rem; cursor: pointer; }
    .subtab-btn.active { background: var(--corp-dark); color: #ffffff; }
    .subpane { display: none; }
    .subpane.active { display: block; }

    /* Cards & Grids */
    .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin-bottom: 24px; }
    .kpi-card { background: #ffffff; border: 1px solid var(--corp-border); border-radius: 12px; padding: 20px; border-top: 3px solid var(--corp-navy); }
    .kpi-card.amber { border-top-color: var(--corp-accent); }
    .kpi-card.green { border-top-color: #16a34a; }
    .kpi-card span { display: block; font-size: 0.74rem; font-weight: 700; text-transform: uppercase; color: var(--corp-muted); margin-bottom: 6px; }
    .kpi-card strong { font-size: 1.55rem; font-weight: 800; color: var(--corp-dark); }

    .panel { background: #ffffff; border: 1px solid var(--corp-border); border-radius: 12px; padding: 24px; margin-bottom: 24px; }
    .panel-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px; margin-bottom: 18px; }
    .panel-head h2 { font-size: 1.05rem; font-weight: 800; color: var(--corp-dark); }
    .panel-head p { font-size: 0.8rem; color: var(--corp-muted); margin-top: 2px; }

    .split-grid { display: grid; grid-template-columns: 350px 1fr; gap: 22px; align-items: start; }
    .form-group { margin-bottom: 13px; }
    .form-group label { display: block; font-size: 0.78rem; font-weight: 700; color: #334155; margin-bottom: 4px; }
    input, select, textarea { width: 100%; padding: 9px 11px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.86rem; background: #f8fafc; color: #0f172a; }
    .btn-primary { background: var(--corp-dark); color: #fff; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 700; font-size: 0.85rem; cursor: pointer; }
    .btn-sm { padding: 5px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; text-decoration: none; display: inline-block; cursor: pointer; border: 1px solid #cbd5e1; background: #f8fafc; color: var(--corp-dark); }
    .btn-sm.warn { background: #fffbeb; border-color: #fde68a; color: #b45309; }
    .btn-sm.danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
    .btn-sm.success { background: #15803d; border-color: #15803d; color: #fff; }

    .filter-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; background: #f8fafc; padding: 14px; border-radius: 10px; border: 1px solid #e2e8f0; margin-bottom: 18px; }
    .filter-bar > div { flex: 1; min-width: 150px; }

    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
    th { background: #f8fafc; color: #475569; font-size: 0.73rem; text-transform: uppercase; letter-spacing: 0.4px; padding: 11px 12px; border-bottom: 2px solid #e2e8f0; text-align: left; }
    td { padding: 11px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .badge { padding: 3px 9px; border-radius: 50px; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; display: inline-block; }
    .b-green { background: #dcfce7; color: #15803d; } .b-red { background: #fee2e2; color: #b91c1c; }
    .b-amber { background: #fef3c7; color: #92400e; } .b-blue { background: #e0e7ff; color: #1e40af; }

    .coaches-3col { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
    .coach-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 14px; }
    .seat-row { display: grid; grid-template-columns: 1fr 1fr 20px 1fr 1fr; gap: 5px; margin-bottom: 6px; align-items: center; }
    .seat-cell { text-align: center; padding: 6px 2px; border-radius: 5px; font-size: 0.72rem; font-weight: 700; background: #fff; border: 1px solid #cbd5e1; }
    .seat-cell.booked { background: #fee2e2; border-color: #fca5a5; color: #b91c1c; }

    @media print { .corp-sidebar, .corp-topbar, .no-print { display: none !important; } .corp-main { margin-left: 0; } }
    @media (max-width: 1024px) { .corp-sidebar { width: 210px; } .corp-main { margin-left: 210px; } .kpi-grid { grid-template-columns: repeat(2, 1fr); } .split-grid, .coaches-3col { grid-template-columns: 1fr; } }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const titles = {
        dashboard: 'Dashboard & Sales Reports',
        operations: 'Operations — Schedules, Fleet & Stations',
        bookings: 'Bookings, Refunds & Seat Occupancy',
        lostfound: 'Lost & Found Verification',
        users: 'Users & Privacy-Safe Audit Logs'
    };

    document.querySelectorAll('.sb-item').forEach(btn => {
        btn.addEventListener('click', function () {
            const tab = this.dataset.tab;
            document.querySelectorAll('.sb-item').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.pane').forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            document.getElementById('pane-' + tab).classList.add('active');
            document.getElementById('topbarTitle').textContent = titles[tab] || 'Operations Portal';
        });
    });

    // Attach auto-calculation listeners for Publish Schedule form
    ['scTrainSelect', 'scOriginSelect', 'scDestSelect', 'scDepTime'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', autoFillScheduleDetails);
            el.addEventListener('input', autoFillScheduleDetails);
        }
    });

    // Attach auto-calculation listener for Edit Schedule Modal
    const editDep = document.getElementById('edit_departure_time');
    if (editDep) {
        editDep.addEventListener('change', function () {
            const depVal = this.value;
            const est = getRouteEstimate(currentEditRoute.orig, currentEditRoute.dest);
            if (!depVal || !est) return;

            const depDate = new Date(depVal);
            if (!isNaN(depDate.getTime())) {
                const arrDate = new Date(depDate.getTime() + est.mins * 60000);
                const pad = n => String(n).padStart(2, '0');
                document.getElementById('edit_arrival_time').value =
                    `${arrDate.getFullYear()}-${pad(arrDate.getMonth() + 1)}-${pad(arrDate.getDate())}T${pad(arrDate.getHours())}:${pad(arrDate.getMinutes())}`;
            }
        });
    }
});

function switchSubTab(prefix, sub, btn) {
    const bar = btn.parentElement;
    bar.querySelectorAll('.subtab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    const section = bar.parentElement;
    section.querySelectorAll('.subpane').forEach(p => p.classList.remove('active'));
    document.getElementById(prefix + '-' + sub).classList.add('active');
}

function filterTableByTrain(tableId, category) {
    document.querySelectorAll('#' + tableId + ' tbody tr[data-train-cat]').forEach(row => {
        row.style.display = (category === 'ALL' || row.getAttribute('data-train-cat') === category) ? '' : 'none';
    });
}

// Official relative travel offsets from KL Sentral (KLS = 0) based on KTMB Jan 2027 Timetable
// Negative (-) = Southbound, Positive (+) = Northbound
const stationOffsets = {
    'JBS': { mins: -280, fare: -45.00 }, // JB Sentral (~4h 40m from KLS)
    'GMS': { mins: -148, fare: -34.00 }, // Gemas (~2h 28m from KLS)
    'KLS': { mins: 0,    fare: 0.00   }, // KL Sentral (Hub)
    'IPH': { mins: 144,  fare: 36.00  }, // Ipoh (~2h 24m from KLS)
    'BWH': { mins: 245,  fare: 59.00  }, // Butterworth (~4h 05m from KLS)
    'PBR': { mins: 278,  fare: 89.00  }  // Padang Besar (~4h 38m from KLS)
};

function getRouteEstimate(origCode, destCode) {
    if (!origCode || !destCode || origCode === destCode) return null;
    const o = stationOffsets[origCode];
    const d = stationOffsets[destCode];
    if (!o || !d) return null;

    const totalMins = Math.abs(d.mins - o.mins);
    const baseFare  = Math.max(15.00, Math.abs(d.fare - o.fare));
    return { mins: totalMins, fare: baseFare };
}

function autoFillScheduleDetails() {
    const originOpt = document.getElementById('scOriginSelect').selectedOptions[0];
    const destOpt   = document.getElementById('scDestSelect').selectedOptions[0];
    const trainOpt  = document.getElementById('scTrainSelect').selectedOptions[0];
    const depVal    = document.getElementById('scDepTime').value;
    const arrInput  = document.getElementById('scArrTime');
    const fareInput = document.getElementById('scFareInput');
    const hintBox   = document.getElementById('scAutoHint');

    const origCode  = originOpt ? originOpt.getAttribute('data-code') : '';
    const destCode  = destOpt ? destOpt.getAttribute('data-code') : '';
    const trainCat  = trainOpt ? (trainOpt.getAttribute('data-class') || '') : '';
    const est       = getRouteEstimate(origCode, destCode);

    if (!est) {
        hintBox.style.display = 'none';
        return;
    }

    // Add RM20 surcharge for ETS Platinum
    let suggestedFare = est.fare;
    if (trainCat === 'ETS Platinum') suggestedFare += 20.00;
    fareInput.value = suggestedFare.toFixed(2);

    // Auto-calculate Arrival Time if Departure Time is provided
    if (depVal) {
        const depDate = new Date(depVal);
        if (!isNaN(depDate.getTime())) {
            const arrDate = new Date(depDate.getTime() + est.mins * 60000);
            const pad = n => String(n).padStart(2, '0');
            arrInput.value = `${arrDate.getFullYear()}-${pad(arrDate.getMonth() + 1)}-${pad(arrDate.getDate())}T${pad(arrDate.getHours())}:${pad(arrDate.getMinutes())}`;
        }
    }

    const hrs = Math.floor(est.mins / 60);
    const mins = est.mins % 60;
    hintBox.style.display = 'block';
    hintBox.textContent = `Estimate ${origCode} → ${destCode}: ~${hrs}h ${mins}m | Suggested fare: RM ${suggestedFare.toFixed(2)} (editable).`;
}

// Edit Schedule Modal Controls
let currentEditRoute = { orig: '', dest: '', trainCat: '' };

function openEditScheduleModal(id, dep, arr, fare, origCode, destCode, trainCat) {
    currentEditRoute = { orig: origCode, dest: destCode, trainCat: trainCat };
    document.getElementById('edit_schedules_id').value = id;
    document.getElementById('editScLabel').textContent = `#${id} (${origCode} → ${destCode})`;
    document.getElementById('edit_departure_time').value = dep;
    document.getElementById('edit_arrival_time').value = arr;
    document.getElementById('edit_ticket_price').value = fare;
    document.getElementById('editScheduleModal').style.display = 'flex';
}

function closeEditScheduleModal() {
    document.getElementById('editScheduleModal').style.display = 'none';
}

// Logout Confirmation Modal Controls
function openLogoutModal() {
    document.getElementById('logoutModal').style.display = 'flex';
}

function closeLogoutModal() {
    document.getElementById('logoutModal').style.display = 'none';
}

// Close modals when clicking outside or pressing Escape
window.addEventListener('click', function (e) {
    const logoutModal = document.getElementById('logoutModal');
    const editModal   = document.getElementById('editScheduleModal');
    if (e.target === logoutModal) closeLogoutModal();
    if (e.target === editModal) closeEditScheduleModal();
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeLogoutModal();
        closeEditScheduleModal();
    }
});
</script>