import { api } from './client';
import type { User } from '@/types/models';

export interface FirebaseLoginResult {
  token: string;
  is_new_user: boolean;
  user: User;
}

export interface Msg91VerifyResult {
  token?: string;
  is_new_user?: boolean;
  user?: User;
  needs_name?: boolean;
  verified_token?: string;
}

export const authApi = {
  loginWithFirebase: (idToken: string, name?: string) =>
    api.post<FirebaseLoginResult>('/auth/firebase', { id_token: idToken, name }),
  verifyMsg91Otp: (accessToken: string) => api.post<Msg91VerifyResult>('/auth/msg91/verify', { access_token: accessToken }),
  verifyAdminOtp: (accessToken: string) =>
    api.post<FirebaseLoginResult>('/auth/msg91/admin-verify', { access_token: accessToken }),
  completeMsg91Signup: (verifiedToken: string, name: string, email: string) =>
    api.post<FirebaseLoginResult>('/auth/msg91/complete-signup', { verified_token: verifiedToken, name, email }),
  register: (name: string, email: string, password: string, passwordConfirmation: string) =>
    api.post<FirebaseLoginResult>('/auth/register', {
      name,
      email,
      password,
      password_confirmation: passwordConfirmation,
    }),
  login: (email: string, password: string) => api.post<FirebaseLoginResult>('/auth/login', { email, password }),
  forgotPassword: (email: string) => api.post<Record<string, never>>('/auth/forgot-password', { email }),
  resetPassword: (token: string, email: string, password: string, passwordConfirmation: string) =>
    api.post<Record<string, never>>('/auth/reset-password', {
      token,
      email,
      password,
      password_confirmation: passwordConfirmation,
    }),
  logout: () => api.post('/auth/logout'),
  me: () => api.get<User>('/me'),
  updatePhone: (phone: string) => api.put<User>('/me', { phone }),
};
