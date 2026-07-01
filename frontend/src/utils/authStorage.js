export function readStoredToken() {
  return localStorage.getItem('token') ?? sessionStorage.getItem('token')
}

export function readCachedUser(token = readStoredToken()) {
  if (!token) return null
  try {
    const raw = sessionStorage.getItem('auth_user')
    if (!raw) return null
    const parsed = JSON.parse(raw)
    if (!parsed?.id || !parsed?.role) return null
    return parsed
  } catch {
    return null
  }
}

export function writeCachedUser(nextUser) {
  if (!nextUser) {
    sessionStorage.removeItem('auth_user')
    return
  }
  sessionStorage.setItem('auth_user', JSON.stringify(nextUser))
}

export function persistStoredToken(nextToken, remember = true) {
  if (remember) {
    localStorage.setItem('token', nextToken)
    sessionStorage.removeItem('token')
  } else {
    sessionStorage.setItem('token', nextToken)
    localStorage.removeItem('token')
  }
}

export function clearAuthStorage() {
  localStorage.removeItem('token')
  sessionStorage.removeItem('token')
  sessionStorage.removeItem('auth_user')
}
