let failed = 0;

function check(name, condition, detail) {
    if (!condition) {
        failed += 1;
        console.log(`FAIL  ${name}${detail ? '\n      ' + detail : ''}`);
        return;
    }
    console.log(`PASS  ${name}`);
}

function section(title) {
    console.log(`\n--- ${title}`);
}

function sequence(pushes) {
    return pushes.map((entry) => (entry.event ? 'event:' + entry.event : Object.keys(entry).join('+')));
}

function eventsNamed(pushes, name) {
    return pushes.filter((entry) => entry.event === name);
}

function failures() {
    return failed;
}

module.exports = { check, section, sequence, eventsNamed, failures };
