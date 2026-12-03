// Sign in with Apple on the web, using Apple's own JS in popup mode. Apple hands
// back an identity token whose audience is the Services ID; the API checks it
// the same way it checks the iPhone app's (APPLE_CLIENT_IDS must list both).

const SCRIPT_URL = 'https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/en_US/appleid.auth.js'

interface AppleSignInResponse {
  authorization: { id_token: string; code: string; state?: string }
  user?: { email?: string; name?: { firstName?: string; lastName?: string } }
}

interface AppleIDAuth {
  init(config: { clientId: string; scope: string; redirectURI: string; usePopup: boolean; state?: string }): void
  signIn(): Promise<AppleSignInResponse>
}

declare global {
  interface Window {
    AppleID?: { auth: AppleIDAuth }
  }
}

export const appleConfig = {
  servicesId: import.meta.env.VITE_APPLE_SERVICES_ID as string | undefined,
  // Must exactly match a Return URL on the Services ID in Apple's developer site.
  redirectUri: (import.meta.env.VITE_APPLE_REDIRECT_URI as string | undefined) ?? `${window.location.origin}/app/`,
}

export function appleConfigured(): boolean {
  return Boolean(appleConfig.servicesId)
}

let loading: Promise<void> | null = null

function loadScript(): Promise<void> {
  if (window.AppleID) return Promise.resolve()
  loading ??= new Promise<void>((resolve, reject) => {
    const script = document.createElement('script')
    script.src = SCRIPT_URL
    script.async = true
    script.onload = () => resolve()
    script.onerror = () => {
      loading = null
      reject(new Error('Couldn’t load Sign in with Apple. Check your connection and try again.'))
    }
    document.head.appendChild(script)
  })
  return loading
}

export interface AppleResult {
  identityToken: string
  name: string | null
}

export async function signInWithApple(): Promise<AppleResult> {
  if (!appleConfig.servicesId) throw new Error('Sign in with Apple isn’t set up for the web yet.')
  await loadScript()
  const auth = window.AppleID!.auth
  auth.init({
    clientId: appleConfig.servicesId,
    scope: 'name email',
    redirectURI: appleConfig.redirectUri,
    usePopup: true,
    state: crypto.randomUUID(),
  })

  let response: AppleSignInResponse
  try {
    response = await auth.signIn()
  } catch (e) {
    const error = (e as { error?: string })?.error
    if (error === 'popup_closed_by_user' || error === 'user_cancelled_authorize') {
      throw new Error('cancelled')
    }
    throw new Error('Sign in with Apple didn’t finish. Try again.')
  }

  const first = response.user?.name?.firstName ?? ''
  const last = response.user?.name?.lastName ?? ''
  const name = `${first} ${last}`.trim()
  return { identityToken: response.authorization.id_token, name: name || null }
}
