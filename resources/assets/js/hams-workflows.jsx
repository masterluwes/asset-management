import React, { useState } from "react";
import { createRoot } from "react-dom/client";

function Icon({ name }) {
    return <i className={'fas fa-' + name} aria-hidden="true" />;
}

const queues = [
    ["All items", "clipboard-check", "No items need attention", "activity", "View activity history"],
    ["Defects", "flag", "No defects need attention", "defects", "View defect reports"],
    ["Inspections", "clipboard-list", "No inspections need attention", "inspections", "Open room inspections"],
    ["Repairs", "tools", "No repairs need attention", "maintenance", "View maintenance queue"],
];

function AttentionQueue({ hrefFor, initialQueue, rememberQueue, repairRows }) {
    const [selected, setSelected] = useState(initialQueue || queues[0][0]);
    const [, symbol, message, target, label] = queues.find(([name]) => name === selected) || queues[0];
    return <>
        <div className="queue-filters" role="group" aria-label="Filter priorities">
            {queues.map(([name]) => <button key={name} aria-pressed={selected === name}
                onClick={() => { setSelected(name); rememberQueue(name); }}>{name}</button>)}
        </div>
        {repairRows.length > 0 && ["All items","Defects","Repairs"].includes(selected) ? <div className="attention-lines" aria-live="polite">
            {repairRows.map(r=><a key={r.tag} href={hrefFor("repairDetail")+"/"+r.tag}><div><strong>Room {r.room} · {r.name}</strong><small>{r.issue}</small></div><span>{r.stage}</span></a>)}
            <a className="queue-section-link" href={hrefFor(target)}>{label} <Icon name="arrow-right"/></a>
        </div> : <div className="queue-outcome" aria-live="polite">
            <strong>{message}</strong>
            {hrefFor(target) && <a href={hrefFor(target)}>{label} <Icon name="arrow-right" /></a>}
        </div>}
    </>;
}

const outcomes = {
    Working: ["check-circle", "Operating as expected", "Include this asset in the inspection summary."],
    Defective: ["exclamation-circle", "A repair may be needed", "Describe the problem in a linked defect report."],
    Missing: ["question-circle", "Asset could not be located", "Report the missing item for property follow-up."],
};

function InspectionCondition({ initialCondition, setCondition, initialNote, setNote, hrefFor, assetLabel, step }) {
    const [selected, select] = useState(initialCondition);
    const report = selected && selected !== "Working" && hrefFor("inspectionDefect");
    return <div className="workflow-body">
        {step && <div className="step-meta"><strong>Room {step.room}</strong><span>Asset {step.index + 1} of {step.total}</span><progress aria-label="Position in room checklist" value={step.index+1} max={step.total}/></div>}
        <fieldset className="condition-picker"><legend>{step?.name || assetLabel || "How did you find the asset?"}</legend>
            {step && <small className="asset-serial">{step.tag}</small>}
            <div>{Object.entries(outcomes).map(([name, [symbol]]) =>
                <button type="button" key={name} aria-pressed={name === selected}
                    onClick={() => { select(name); setCondition(name); }}>
                    <Icon name={symbol} />{name}
                </button>)}</div>
        </fieldset>
        <label htmlFor="inspection-note">Inspection notes</label>
        <textarea id="inspection-note" rows="3" defaultValue={initialNote} onChange={event => setNote(event.target.value)} placeholder="Describe what you observed" />
        <div aria-live="polite">{selected && <div className="workflow-result">
            <Icon name={outcomes[selected][0]} /><div><strong>{outcomes[selected][1]}</strong>
                <p>{outcomes[selected][2]}</p>{report && <a href={report}>Preview linked report <Icon name="arrow-right" /></a>}
            </div></div>}</div>
    </div>;
}

const instructions = {
    Reported: "The reported defect is ready for triage.",
    Assigned: "A maintenance team member has been assigned to the repair.",
    "In Progress": "Maintenance records the action taken and progress on the repair.",
    Resolved: "Repair work is complete and awaits verification.",
    Verified: "The repair outcome has been checked and the workflow is complete.",
};

function RepairJourney({ stages, progressEditor, repairDraft, updateRepair, repairStage }) {
    const [selected, setSelected] = useState(progressEditor ? repairDraft.stage : repairStage || "");
    const index = stages.indexOf(selected);
    return <div className="workflow-body">
        <label>{progressEditor ? "Next status" : "Preview a workflow stage"}<select value={selected} onChange={event => {
            setSelected(event.target.value);
            if (progressEditor) updateRepair("stage", event.target.value);
        }}>
            <option value="">Select a stage</option>{(progressEditor ? ["In Progress","Resolved"] : stages).map(stage => <option key={stage}>{stage}</option>)}
        </select></label>
        <ol className="journey">{stages.map((stage, i) => {
            const state = !selected ? "" : i === index ? "Current" : i < index ? "Completed" : "Upcoming";
            return <li key={stage} data-state={state} aria-current={i === index ? "step" : undefined}>
                <span className="journey-mark"><Icon name={state === "Completed" ? "check" : "circle"} /></span>
                <div><strong>{stage}</strong> {state && <small className="status-badge">{state}</small>}
                    <small className="byline">Responsible person — · Date —</small></div>
            </li>;
        })}</ol>
        <div aria-live="polite">{selected && <div className="workflow-result"><Icon name="route" /><div>
            <strong>{selected}</strong><p>{instructions[selected]}</p>
        </div></div>}</div>
        {progressEditor && <div className="repair-fields">{[["action","Action taken"],["remarks","Remarks"]].map(([key,label]) =>
            <div key={key}><label htmlFor={'repair-'+key}>{label}</label><textarea id={'repair-'+key} rows="3" defaultValue={repairDraft[key]} onChange={e=>updateRepair(key,e.target.value)} /></div>)}</div>}
    </div>;
}

const workActions = {
    inspections: ["clipboard-check","Inspect a room","Check the condition of each asset in the room."],
    assigned: ["wrench","Assigned repairs","Review your assignments and update repair progress."],
    reportDefect: ["flag","Report a defect","Identify the asset and describe the problem."],
    roomAssets: ["boxes","Room assets","Look up equipment by room or asset tag."],
    history: ["history","Inspection history","Read previous room inspection records."],
    verification: ["check-double","Verify repairs","Review resolved work and record a decision."],
    reports: ["chart-bar","Reports and exports","Preview reports by period and location."],
    work: ["tools","Maintenance work list","Browse reported and assigned issues."],
    completed: ["check-circle","Completed repairs","Review completed work."],
    notifications: ["bell","Notifications","Check your workspace inbox."],
    profile: ["user-circle","My profile","Review account settings and sessions."],
};

function ShiftHome({ roleName, activeRole, hrefFor, resume }) {
    const maintenance = activeRole === "maintenance";
    const ids = (maintenance
        ? ["assigned","work","completed","reportDefect","inspections","notifications","profile"]
        : ["inspections","reportDefect","roomAssets","history","verification","reports","notifications","profile"]).filter(id=>hrefFor(id));
    function actionInfo(id) {
        if (maintenance && id === "inspections") return ["clipboard-check","Assigned inspections","Review rooms assigned to you."];
        return workActions[id];
    }
    const first=ids[0], rest=resume ? ids : ids.slice(1);
    const [symbol,label,hint]=actionInfo(first);
    return <div className={'shift-home '+(maintenance?'repair-shift':'room-shift')}>
        <section className="shift-lead">
            <div><h2>{resume?.context || (maintenance ? "Your repair queue" : "Room operations")}</h2><p>{resume?.detail || hint}</p></div>
            <a href={resume?.href || hrefFor(first)} className="button primary">{resume?.label || label} <Icon name="arrow-right"/></a>
        </section>
        <section aria-label="Workspace actions" className="shift-actions">
            {rest.map(id=>{const [icon,label,hint]=actionInfo(id); return <a key={id} href={hrefFor(id)}>
                <span className="shift-icon"><Icon name={icon}/></span><span><strong>{label}</strong><small>{hint}</small></span><Icon name="angle-right"/>
            </a>;})}
        </section>
    </div>;
}
function RepairQueue({ repairRows, queuePage, recordHref, queueFilter, rememberFilter }) {
    const [filter, setFilter]=useState(queueFilter);
    const change=(key,value)=>{const next={...filter,[key]:value};setFilter(next);rememberFilter(next);};
    const rows=repairRows.filter(r=>(!filter.stage || r.stage===filter.stage) &&
        filter.search.toLowerCase().trim().split(/\s+/).every(term=>[r.room,r.name,r.tag,r.issue,r.stage].join(" ").toLowerCase().includes(term)));
    return <div className="repair-queue"><div className="queue-tools">
        <label>Search<input type="search" placeholder="Room, asset or issue" value={filter.search} onChange={e=>change("search",e.target.value)}/></label>
        <label>Repair status<select value={filter.stage} onChange={e=>change("stage",e.target.value)}>
            <option value="">All statuses</option>{["Reported","Assigned","In Progress","Resolved","Verified"].map(s=><option key={s}>{s}</option>)}</select></label>
    </div>{repairRows.length > 0 && <p className="queue-total" role="status">{rows.length} of {repairRows.length} repairs</p>}
    {rows.map(r=><article className="repair-line" key={r.tag}><div>
        <h3>Room {r.room} <span>·</span> {r.name}</h3><small className="asset-serial">{r.tag}</small><p>{r.issue}</p>
        </div><span className="repair-status">{r.stage}</span><div className="repair-links">
        <a href={recordHref(queuePage==="defects"?"defectDetail":"repairDetail",r.tag)}>View details</a>
        {["assigned","maintenance"].includes(queuePage) && <a className="button primary" href={recordHref("progress",r.tag)}>Update progress</a>}
        </div></article>)}
    {!rows.length && <div className="empty" role="status">
        <strong>{repairRows.length ? "No matching repairs" : queuePage==="defects" ? "No defects reported" : queuePage==="assigned" ? "No maintenance tasks assigned" : "No repairs recorded"}</strong>
        {repairRows.length > 0 ? <button className="button" onClick={()=>{const reset={search:"",stage:""};setFilter(reset);rememberFilter(reset);}}>Clear filters</button> :
        <a href={recordHref(queuePage==="defects"?"defectDetail":"repairDetail","")}>Preview {queuePage==="defects"?"defect":"repair"} details</a>}
    </div>}
    </div>;
}

function DefectLocation({ assets }) {
    const [floor,setFloor]=useState(""), [room,setRoom]=useState(""), [tag,setTag]=useState("");
    const floors=[...new Set(assets.map(a=>a.room.floor))];
    const rooms=[...new Set(assets.filter(a=>a.room.floor===floor).map(a=>a.room.number))];
    return <section className="panel"><header className="panel-head"><h2>Asset location</h2></header><div className="formgrid">
        <label>Floor<select value={floor} onChange={e=>{setFloor(e.target.value);setRoom("");setTag("");}}><option value="">Select floor</option>{floors.map(f=><option key={f}>{f}</option>)}</select></label>
        <label>Room<select disabled={!floor} value={room} onChange={e=>{setRoom(e.target.value);setTag("");}}><option value="">Select room</option>{rooms.map(r=><option key={r}>{r}</option>)}</select></label>
        <label>Asset<select disabled={!room} value={tag} onChange={e=>setTag(e.target.value)}><option value="">Select asset</option>{assets.filter(a=>a.room.number===room).map(a=><option key={a.tag} value={a.tag}>{a.name} · {a.tag}</option>)}</select></label>
    </div></section>;
}
const sectionIcons = {
    "Property operations": "building", Maintenance: "tools", Administration: "briefcase",
    "System administration": "server", "Technical operations": "sliders-h", Account: "user-circle",
};

function SidebarNavigation({ navigation, activeItem, currentPage, expandSidebar }) {
    const activeSection = navigation.find(item => item.id === activeItem)?.group;
    const [open, setOpen] = useState(activeSection === "Workspace" ? null : activeSection);
    const groups = new Map();
    for (const item of navigation) {
        if (!groups.has(item.group)) groups.set(item.group, []);
        groups.get(item.group).push(item);
    }
    function destination(item) {
        return <a key={item.id} href={item.href} title={item.label} aria-label={item.label}
            aria-current={currentPage === item.id ? "page" : undefined}
            className={activeItem === item.id ? "active" : undefined}>
            <Icon name={item.icon}/><span>{item.label}</span>
        </a>;
    }
    return <>{Array.from(groups, ([group, items]) => {
        if (group === "Workspace") return <div className="nav-group nav-home" key={group}>{items.map(destination)}</div>;
        const panelId = "nav-" + group.toLowerCase().replaceAll(" ", "-");
        const expanded = open === group;
        return <div className="nav-group nav-section" key={group}>
            <button type="button" className="section-toggle" title={group} aria-label={group}
                aria-controls={panelId} aria-expanded={expanded} data-current={activeSection === group}
                onClick={() => { const wasCompact = expandSidebar(); setOpen(wasCompact || !expanded ? group : null); }}>
                <Icon name={sectionIcons[group]}/><span>{group}</span><i aria-hidden="true" className="fas fa-chevron-right disclosure-arrow"/>
            </button>
            <div id={panelId} className="section-links" hidden={!expanded}>{items.map(destination)}</div>
        </div>;
    })}</>;
}
const components = { navigation: SidebarNavigation, priorities: AttentionQueue, condition: InspectionCondition, journey: RepairJourney, shift: ShiftHome, defectLocation: DefectLocation, repairQueue: RepairQueue };
const roots = [];

// The existing workspace owns navigation. Release each React root before it replaces the page.
window.hamsWorkflows = {
    mount(container, props) {
        container.querySelectorAll("[data-workflow]").forEach(element => {
            const Component = components[element.dataset.workflow];
            const root = createRoot(element);
            roots.push(root);
            root.render(<Component {...props} />);
        });
    },
    unmount() {
        roots.splice(0).forEach(root => root.unmount());
    },
};
