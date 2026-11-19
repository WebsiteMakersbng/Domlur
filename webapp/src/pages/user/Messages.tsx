import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { conversationsApi } from '@/api/conversations';
import { useAuth } from '@/auth/AuthContext';

export function Messages() {
  const { id } = useParams();
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const [draft, setDraft] = useState('');
  const [attachment, setAttachment] = useState<File | null>(null);

  const { data: conversations } = useQuery({ queryKey: ['conversations'], queryFn: conversationsApi.list });
  const { data: thread } = useQuery({
    queryKey: ['conversation', id],
    queryFn: () => conversationsApi.get(Number(id)),
    enabled: Boolean(id),
  });

  useEffect(() => {
    if (id) conversationsApi.markRead(Number(id)).then(() => queryClient.invalidateQueries({ queryKey: ['conversations'] }));
  }, [id, queryClient]);

  const send = useMutation({
    mutationFn: () => conversationsApi.send(Number(id), draft, attachment ?? undefined),
    onSuccess: () => {
      setDraft('');
      setAttachment(null);
      queryClient.invalidateQueries({ queryKey: ['conversation', id] });
      queryClient.invalidateQueries({ queryKey: ['conversations'] });
    },
  });

  return (
    <div className="mx-auto grid h-[calc(100vh-4rem)] max-w-5xl grid-cols-1 md:grid-cols-[300px_1fr]">
      <aside className="overflow-y-auto border-r border-brand-hairline">
        <h1 className="p-4 text-lg font-bold text-brand-ink">Messages</h1>
        {conversations?.length === 0 && <p className="px-4 text-sm text-brand-muted">No conversations yet.</p>}
        {conversations?.map((c) => (
          <Link
            key={c.id}
            to={`/messages/${c.id}`}
            className={`block border-b border-brand-hairline p-4 hover:bg-brand-canvas ${String(c.id) === id ? 'bg-brand-canvas' : ''}`}
          >
            <div className="flex items-center justify-between">
              <span className="font-semibold text-brand-ink">{c.other_participant?.name ?? 'Unknown'}</span>
              {c.unread_count > 0 && (
                <span className="rounded-full bg-brand-amber px-2 py-0.5 text-xs font-bold text-white">
                  {c.unread_count}
                </span>
              )}
            </div>
            <p className="line-clamp-1 text-sm text-brand-muted">{c.last_message}</p>
          </Link>
        ))}
      </aside>

      <section className="flex flex-col">
        {!id && <div className="flex flex-1 items-center justify-center text-brand-muted">Select a conversation</div>}
        {id && thread && (
          <>
            <div className="border-b border-brand-hairline p-4 font-bold text-brand-ink">
              {thread.participants.find((p) => p.id !== user?.id)?.name}
            </div>
            <div className="flex-1 space-y-3 overflow-y-auto p-4">
              {thread.messages.map((m) => (
                <div key={m.id} className={`flex ${m.is_mine ? 'justify-end' : 'justify-start'}`}>
                  <div
                    className={`max-w-xs rounded-2xl px-4 py-2 text-sm ${
                      m.is_mine ? 'bg-brand-amber text-white' : 'bg-brand-canvas text-brand-ink'
                    }`}
                  >
                    {m.body}
                    {m.attachment_url &&
                      (/\.(png|jpe?g|gif|webp)$/i.test(m.attachment_url) ? (
                        <a href={m.attachment_url} target="_blank" rel="noreferrer" className="mt-2 block">
                          <img src={m.attachment_url} alt="Attachment" className="max-h-40 rounded-lg" />
                        </a>
                      ) : (
                        <a href={m.attachment_url} target="_blank" rel="noreferrer" className="mt-1 block underline">
                          Download attachment
                        </a>
                      ))}
                  </div>
                </div>
              ))}
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                if (draft.trim() || attachment) send.mutate();
              }}
              className="border-t border-brand-hairline p-4"
            >
              {attachment && (
                <div className="mb-2 flex items-center justify-between rounded-lg bg-brand-canvas px-3 py-1.5 text-xs text-brand-charcoal-soft">
                  <span className="truncate">{attachment.name}</span>
                  <button type="button" onClick={() => setAttachment(null)} className="ml-2 font-bold text-brand-danger">
                    &times;
                  </button>
                </div>
              )}
              <div className="flex gap-2">
                <label className="flex cursor-pointer items-center rounded-lg border border-brand-hairline px-3 text-sm font-semibold text-brand-muted hover:bg-brand-canvas">
                  Attach
                  <input
                    type="file"
                    accept="image/*,.pdf"
                    className="hidden"
                    onChange={(e) => setAttachment(e.target.files?.[0] ?? null)}
                  />
                </label>
                <input
                  value={draft}
                  onChange={(e) => setDraft(e.target.value)}
                  placeholder="Type a message…"
                  className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                />
                <button
                  disabled={send.isPending}
                  className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                >
                  Send
                </button>
              </div>
            </form>
          </>
        )}
      </section>
    </div>
  );
}
