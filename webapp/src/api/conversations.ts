import { api } from './client';

export interface ConversationSummary {
  id: number;
  other_participant: { id: number; name: string } | null;
  last_message: string | null;
  last_message_at: string;
  unread_count: number;
}

export interface ConversationMessage {
  id: number;
  sender_id: number;
  sender_name: string | null;
  body: string;
  attachment_url: string | null;
  is_mine: boolean;
  is_read: boolean;
  created_at: string;
}

export interface ConversationDetail {
  id: number;
  participants: { id: number; name: string }[];
  messages: ConversationMessage[];
}

export const conversationsApi = {
  list: () => api.get<ConversationSummary[]>('/conversations'),
  start: (recipientId: number, body: string) =>
    api.post<ConversationSummary>('/conversations', { recipient_id: recipientId, body }),
  get: (id: number) => api.get<ConversationDetail>(`/conversations/${id}`),
  send: (id: number, body: string, attachment?: File) => {
    if (!attachment) return api.post<ConversationMessage>(`/conversations/${id}/messages`, { body });
    const fd = new FormData();
    if (body) fd.append('body', body);
    fd.append('attachment', attachment);
    return api.post<ConversationMessage>(`/conversations/${id}/messages`, fd);
  },
  markRead: (id: number) => api.post(`/conversations/${id}/read`),
};
