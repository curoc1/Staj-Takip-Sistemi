const {execFileSync} = require('node:child_process');
const path = require('node:path');
module.exports = async function(context) {
  if (context.electronPlatformName !== 'darwin') return;
  const bundle = path.join(context.appOutDir, context.packager.appInfo.productFilename + '.app');
  execFileSync('codesign', ['--force', '--deep', '--sign', '-', '--entitlements', path.join(__dirname, 'mac.entitlements.plist'), bundle], {stdio:'inherit'});
  execFileSync('codesign', ['--verify', '--deep', '--strict', bundle], {stdio:'inherit'});
};
