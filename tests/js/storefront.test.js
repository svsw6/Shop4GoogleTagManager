const { failures } = require('./support/check');

const SUITES = [
    require('./suites/listing'),
    require('./suites/cart'),
    require('./suites/engagement'),
    require('./suites/checkout'),
    require('./suites/consent'),
];

async function main() {
    for (const suite of SUITES) {
        await suite();
    }

    console.log('');
    if (failures() === 0) {
        console.log('OK - alle Storefront-Tests bestanden');
        process.exit(0);
    }
    console.log(`FEHLER - ${failures()} Test(s) fehlgeschlagen`);
    process.exit(1);
}

main().catch((error) => {
    console.error(error);
    process.exit(1);
});
