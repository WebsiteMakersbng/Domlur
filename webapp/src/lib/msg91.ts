// Thin Promise wrapper around the callback-based window.sendOtp/verifyOtp
// exposed by MSG91's otp-provider.js (loaded + configured in index.html).
// Mirrors mobile/lib/services/auth_api.dart's MSG91 methods field-for-field.

interface Msg91Response {
  type: 'success' | 'error';
  message: string;
}

declare global {
  interface Window {
    sendOtp?: (identifier: string, onSuccess: (data: Msg91Response) => void, onFailure: (error: Msg91Response) => void) => void;
    verifyOtp?: (
      otp: string,
      onSuccess: (data: Msg91Response) => void,
      onFailure: (error: Msg91Response) => void,
      reqId?: string,
    ) => void;
  }
}

function widgetReady(): boolean {
  return typeof window.sendOtp === 'function' && typeof window.verifyOtp === 'function';
}

/** phoneWithCountryCode: MSG91's own convention — country code, no "+", e.g. "918148983135". */
export function sendPhoneOtp(phoneWithCountryCode: string): Promise<string> {
  return new Promise((resolve, reject) => {
    if (!widgetReady()) {
      reject(new Error('Phone sign-in is still loading — please try again in a moment.'));
      return;
    }
    window.sendOtp!(
      phoneWithCountryCode,
      (data) => resolve(data.message), // reqId
      (error) => reject(new Error(error.message || 'Could not send the code. Check the number and try again.')),
    );
  });
}

/** Resolves with the MSG91 access-token to hand to the backend for server-side verification. */
export function verifyPhoneOtp(otp: string, reqId: string): Promise<string> {
  return new Promise((resolve, reject) => {
    if (!widgetReady()) {
      reject(new Error('Phone sign-in is still loading — please try again in a moment.'));
      return;
    }
    window.verifyOtp!(
      otp,
      (data) => resolve(data.message), // access-token
      () => reject(new Error('That code is incorrect or expired.')),
      reqId,
    );
  });
}
