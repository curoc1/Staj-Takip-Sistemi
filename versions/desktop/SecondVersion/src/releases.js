'use strict';

const REPO = 'curoc1/Staj-Takip-Sistemi';
const RELEASE_PAGE = `https://github.com/${REPO}/releases/latest`;
const API = `https://api.github.com/repos/${REPO}/releases/latest`;

function installation(platform, packaged, env) {
  if (!packaged) return 'development';
  if (platform === 'darwin') return 'mac';
  if (platform === 'linux') return env.APPIMAGE ? 'appimage' : 'linux';
  if (platform !== 'win32') return 'development';
  return env.PORTABLE_EXECUTABLE_FILE || env.PORTABLE_EXECUTABLE_DIR ? 'portable' : 'nsis';
}

function versionParts(tag) {
  if (typeof tag !== 'string') return null;
  const match = /^(?:(?:sts-)?desktop-)?v?(0|[1-9]\d{0,8})\.(0|[1-9]\d{0,8})\.(0|[1-9]\d{0,8})$/i.exec(tag);
  return match && match.slice(1).map(Number);
}

function compareRelease(current, release) {
  const local = versionParts(current);
  const remote = versionParts(release?.tag_name);
  if (!local || !remote || release.draft !== false || release.prerelease !== false) {
    return { status: 'unavailable' };
  }
  const i = remote.findIndex((part, index) => part !== local[index]);
  return {
    status: i >= 0 && remote[i] > local[i] ? 'available' : 'current',
    latest: remote.join('.')
  };
}

async function checkLatest(current, request = fetch) {
  try {
    const response = await request(API, {
      method: 'GET', redirect: 'error', credentials: 'omit', cache: 'no-store',
      signal: AbortSignal.timeout(10000),
      headers: { Accept: 'application/vnd.github+json', 'User-Agent': 'STS-Desktop' }
    });
    if (!response.ok) {
      await response.body?.cancel();
      if (response.status === 404) return { status: 'unavailable' };
      if ([403, 429].includes(response.status)) return { status: 'limited' };
      return { status: 'error' };
    }
    return compareRelease(current, await response.json());
  } catch {
    return { status: 'error' };
  }
}

module.exports = { installation, compareRelease, checkLatest, RELEASE_PAGE };
