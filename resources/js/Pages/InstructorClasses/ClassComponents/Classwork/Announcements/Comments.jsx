import React, { useEffect, useId, useRef, useState } from 'react'
import axios from 'axios'
import { toast } from 'sonner'
import { ChevronDown, ChevronUp, Loader2, MessageSquare, SendHorizontal, Trash2, X } from 'lucide-react'

import { Avatar, AvatarFallback } from '@/Components/ui/avatar'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { cn } from '@/Lib/Utils'

import { ErrorNotice, formatDateTime, useClassworkMutation, useClassworkQuery } from '../Shared/api'
import { initials, personName, whenPosted } from './format'

const MAX_LENGTH = 1000
// Threads are two replies deep (ClassworkController::REPLY_DEPTH): a reply to
// the deepest one would land under its parent instead, so those have no Reply.
const DEEPEST = 2

function authorName(comment) {
    return comment.author ? personName(comment.author) : 'Former member'
}

// Every reply under a comment, at any depth.
function countReplies(comment) {
    return (comment.replies ?? []).reduce((total, reply) => total + 1 + countReplies(reply), 0)
}

function containsComment(comment, id) {
    return comment.id === id || (comment.replies ?? []).some((reply) => containsComment(reply, id))
}

/**
 * A one-line box that grows as you type. Enter sends; Shift+Enter starts a
 * new line; Escape cancels when there is somewhere to go back to. A reply
 * box can start with a suggested "@Name": Backspace at the start of the
 * text, or its ×, removes it, like deleting it as text.
 */
function CommentForm({ label, placeholder, sendLabel, pending, onSend, onCancel, mention = null, autoFocus = false, compact = false }) {
    const [text, setText] = useState('')
    const [mentioned, setMentioned] = useState(Boolean(mention))
    const inputId = useId()
    const hintId = useId()
    const input = useRef(null)

    useEffect(() => {
        if (autoFocus) input.current?.focus()
    }, [autoFocus])

    function send() {
        const body = text.trim()
        if (!body || pending) return

        onSend(body, () => {
            setText('')
            if (input.current) input.current.style.height = ''
        }, mentioned)
    }

    function removeMention() {
        setMentioned(false)
        input.current?.focus()
    }

    function grow(element) {
        element.style.height = 'auto'
        element.style.height = `${Math.min(element.scrollHeight, 160)}px`
    }

    return (
        <form
            className="flex items-end gap-2"
            onSubmit={(event) => {
                event.preventDefault()
                send()
            }}
        >
            <label htmlFor={inputId} className="sr-only">{label}</label>
            {mentioned && (
                <span id={hintId} className="sr-only">
                    Starts with @{mention}. Press Backspace at the start of the text to remove it.
                </span>
            )}
            <div
                className={cn(
                    'flex min-h-9 min-w-0 flex-1 items-start rounded-[18px] border border-input bg-background px-4 focus-within:ring-2 focus-within:ring-ring',
                    compact && 'min-h-8 rounded-2xl',
                    pending && 'opacity-60'
                )}
            >
                {mentioned && (
                    <span className={cn('mr-1 inline-flex shrink-0 items-center gap-0.5 rounded bg-primary/10 pl-1 text-sm font-medium text-primary', compact ? 'mt-1 leading-5' : 'mt-1.5 leading-6')}>
                        @{mention}
                        <button
                            type="button"
                            onClick={removeMention}
                            disabled={pending}
                            aria-label={`Remove mention of ${mention}`}
                            title="Remove mention"
                            className="rounded px-1 text-primary/70 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <X className="size-3" aria-hidden="true" />
                        </button>
                    </span>
                )}
                <textarea
                    ref={input}
                    id={inputId}
                    rows={1}
                    value={text}
                    maxLength={MAX_LENGTH}
                    disabled={pending}
                    placeholder={mentioned ? 'Add a reply…' : placeholder}
                    aria-describedby={mentioned ? hintId : undefined}
                    onChange={(event) => {
                        setText(event.target.value)
                        grow(event.target)
                    }}
                    onKeyDown={(event) => {
                        const { selectionStart, selectionEnd } = event.currentTarget

                        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
                            event.preventDefault()
                            send()
                        } else if (event.key === 'Escape' && onCancel) {
                            event.preventDefault()
                            onCancel()
                        } else if (event.key === 'Backspace' && mentioned && selectionStart === 0 && selectionEnd === 0) {
                            // Backspace at the start deletes the mention, as if it were text.
                            event.preventDefault()
                            setMentioned(false)
                        }
                    }}
                    className={cn(
                        'min-w-0 flex-1 resize-none bg-transparent py-1.5 text-sm leading-6 placeholder:text-muted-foreground focus-visible:outline-none',
                        compact && 'py-1 leading-5'
                    )}
                />
            </div>
            {onCancel && (
                <Button type="button" variant="ghost" size="sm" className="h-8 shrink-0 rounded-full px-3 text-xs" disabled={pending} onClick={onCancel}>
                    Cancel
                </Button>
            )}
            <Button type="submit" variant="ghost" size="icon" className={cn('shrink-0 rounded-full text-primary', compact ? 'size-8' : 'size-9')}
                disabled={!text.trim() || pending} aria-label={sendLabel}>
                {pending
                    ? <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                    : <SendHorizontal className="size-4" aria-hidden="true" />}
            </Button>
        </form>
    )
}

/**
 * One comment or reply: avatar, name, text, and its Reply and Delete
 * actions. The reply box opens right under it.
 */
function CommentRow({ comment, top, canReply, replying, onReply, replyForm, onDelete, deleting }) {
    const [confirming, setConfirming] = useState(false)
    const name = authorName(comment)
    const kind = top ? 'comment' : 'reply'
    const replies = countReplies(comment)

    return (
        <div className={cn('flex', top ? 'gap-3' : 'gap-2.5')}>
            <Avatar className={cn('shrink-0', top ? 'size-8' : 'size-6')}>
                <AvatarFallback className={cn('font-semibold', top ? 'text-xs' : 'text-[10px]', comment.is_teacher ? 'bg-primary/10 text-primary' : 'bg-muted')}>
                    {comment.author ? initials(comment.author) : '?'}
                </AvatarFallback>
            </Avatar>

            <div className="min-w-0 flex-1">
                <div className="flex items-start gap-2">
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-sm">
                            <span className="font-medium text-foreground">{name}</span>
                            {comment.is_teacher && (
                                <Badge variant="secondary" className="h-4 rounded px-1 text-[10px] font-medium">Instructor</Badge>
                            )}
                            <time dateTime={comment.created_at} title={formatDateTime(comment.created_at)} className="text-xs text-muted-foreground">
                                {whenPosted(comment.created_at)}
                            </time>
                        </div>
                        <p className="whitespace-pre-wrap break-words text-sm text-foreground">
                            {comment.reply_to && (
                                <span className="font-medium text-primary">@{personName(comment.reply_to)} </span>
                            )}
                            {comment.body}
                        </p>
                    </div>

                    {comment.can_delete && (confirming ? (
                        <div className="flex shrink-0 items-start gap-1">
                            <Button type="button" variant="destructive" size="sm" className="h-7 px-2 text-xs" disabled={deleting}
                                onClick={() => onDelete(comment)}>
                                {deleting
                                    ? 'Deleting…'
                                    : replies > 0 ? `Delete with ${replies} repl${replies === 1 ? 'y' : 'ies'}` : 'Delete'}
                            </Button>
                            <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" disabled={deleting}
                                onClick={() => setConfirming(false)}>
                                Cancel
                            </Button>
                        </div>
                    ) : (
                        <Button type="button" variant="ghost" size="icon" className="size-7 shrink-0 text-muted-foreground hover:text-destructive"
                            aria-label={`Delete ${comment.mine ? 'your' : `${name}’s`} ${kind}`} title={`Delete ${kind}`}
                            onClick={() => setConfirming(true)}>
                            <Trash2 className="size-3.5" aria-hidden="true" />
                        </Button>
                    ))}
                </div>

                {canReply && (
                    <button
                        type="button"
                        onClick={() => onReply(comment)}
                        aria-expanded={replying}
                        aria-label={`Reply to ${comment.mine ? 'your' : `${name}’s`} ${kind}`}
                        className="-ml-2 mt-0.5 rounded-full px-2 py-1 text-xs font-medium text-foreground transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        Reply
                    </button>
                )}

                {replying && <div className="mt-1">{replyForm}</div>}
            </div>
        </div>
    )
}

/*
 * A thread's line is drawn in pieces: down from the avatar, along past each
 * reply, and curving into each one. Every piece has a wider invisible strip
 * around it, so the line is easy to point at. Hovering any piece lights up
 * the whole line; clicking it folds or opens the replies.
 */
const lineColor = (active) => cn('transition-colors', active ? 'border-foreground/70' : 'border-border')

// Straight down a box's left edge (or from `top`), centred on `left`.
function LineDown({ line, className, button = false, label }) {
    const Tag = button ? 'button' : 'span'

    return (
        <Tag
            {...(button ? { type: 'button', 'aria-label': label, title: label } : { 'aria-hidden': true })}
            onClick={line.toggle}
            onMouseEnter={() => line.hover(true)}
            onMouseLeave={() => line.hover(false)}
            className={cn('absolute bottom-0 w-[11px] -translate-x-[5px] cursor-pointer rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring', className)}
        >
            <span className={cn('pointer-events-none absolute inset-y-0 left-[5px] border-l', lineColor(line.active))} />
        </Tag>
    )
}

// The curve from the line into an item under it; the line goes on past it
// unless it's the last.
function Elbow({ line, last, height = 24 }) {
    return (
        <>
            {!last && <LineDown line={line} className="left-0 top-0" />}
            <span
                aria-hidden="true"
                onClick={line.toggle}
                onMouseEnter={() => line.hover(true)}
                onMouseLeave={() => line.hover(false)}
                className="absolute -left-[5px] top-0 w-[23px] cursor-pointer"
                style={{ height: height + 5 }}
            >
                <span className={cn('pointer-events-none absolute left-[5px] top-0 w-4 rounded-bl-xl border-b border-l', lineColor(line.active))} style={{ height }} />
            </span>
        </>
    )
}

/**
 * A comment and everything under it. Replies hang off a line from the
 * avatar, YouTube style. A comment's replies fold away behind "N replies";
 * a reply's behind "View reply". Clicking the line folds them too.
 */
function Thread({ comment, top = false, depth = 0, rootId, state }) {
    const { canComment, replyingId, startReply, replyForm, isOpen, setThreadOpen, onDelete, removingId, removing } = state
    const replies = comment.replies ?? []
    const total = countReplies(comment)
    const open = isOpen(comment.id, top)
    const showReplies = replies.length > 0 && open
    const [lineHovered, setLineHovered] = useState(false)
    const id = useId()
    const name = authorName(comment)
    const count = `${total} ${total === 1 ? 'reply' : 'replies'}`

    const line = {
        active: lineHovered,
        hover: setLineHovered,
        toggle: () => {
            setLineHovered(false)
            setThreadOpen(comment.id, !open)
        },
    }

    // Folded replies of a reply still hang off its line, behind "View reply".
    const drawLine = showReplies || (!top && total > 0)

    return (
        <>
            <div className="relative">
                {drawLine && (
                    <LineDown
                        line={line}
                        className={top ? 'left-4 top-10' : 'left-3 top-7'}
                        // Keyboard users fold a reply's replies here; a
                        // comment's have the "Hide replies" button.
                        button={!top && showReplies}
                        label={`Hide replies to ${name}`}
                    />
                )}
                <CommentRow
                    comment={comment}
                    top={top}
                    canReply={canComment && depth < DEEPEST}
                    replying={replyingId === comment.id}
                    onReply={(target) => startReply(target, rootId)}
                    replyForm={replyingId === comment.id ? replyForm : null}
                    onDelete={onDelete}
                    deleting={removing && removingId === comment.id}
                />
            </div>

            {top && total > 0 && !open && (
                <button
                    type="button"
                    onClick={() => setThreadOpen(comment.id, true)}
                    aria-expanded={false}
                    aria-controls={id}
                    className="ml-8 mt-1 inline-flex h-8 items-center gap-1.5 rounded-full px-2.5 text-sm font-medium text-primary transition-colors hover:bg-primary/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <ChevronDown className="size-4" aria-hidden="true" />
                    {count}
                </button>
            )}

            {!top && total > 0 && !open && (
                <div className="relative ml-3 pl-6 pt-2">
                    <Elbow line={line} last />
                    <button
                        type="button"
                        onClick={() => setThreadOpen(comment.id, true)}
                        aria-expanded={false}
                        aria-controls={id}
                        aria-label={`View ${count} to ${name}`}
                        className="-ml-2 inline-flex h-8 items-center gap-1.5 rounded-full px-2.5 text-sm font-medium text-foreground transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        {total === 1 ? 'View reply' : `View ${count}`}
                        <ChevronDown className="size-4" aria-hidden="true" />
                    </button>
                </div>
            )}

            {showReplies && (
                <ul id={id} className={top ? 'ml-4' : 'ml-3'} aria-label={`Replies to ${name}`}>
                    {replies.map((reply, index) => (
                        <li key={reply.id} className="relative pl-6 pt-3">
                            <Elbow line={line} last={!top && index === replies.length - 1} />
                            <Thread comment={reply} depth={depth + 1} rootId={rootId} state={state} />
                        </li>
                    ))}
                    {top && (
                        <li className="relative pl-6 pt-2">
                            <Elbow line={line} last />
                            <button
                                type="button"
                                onClick={() => setThreadOpen(comment.id, false)}
                                aria-expanded
                                aria-controls={id}
                                className="-ml-2 inline-flex h-8 items-center gap-1.5 rounded-full px-2.5 text-sm font-medium text-foreground transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                Hide replies
                                <ChevronUp className="size-4" aria-hidden="true" />
                            </button>
                        </li>
                    )}
                </ul>
            )}
        </>
    )
}

/**
 * Class comments under a posted announcement, with replies nested under
 * them two levels deep. The list loads when opened; students can comment
 * and reply while comments are on, the teacher always can.
 */
export default function Comments({ post, manage, startOpen = false, label }) {
    const count = post.comments_count
    const [open, setOpen] = useState(startOpen && count > 0)
    const [removingId, setRemovingId] = useState(null)
    // The comment being replied to, and the top-level comment it sits under.
    const [replying, setReplying] = useState(null)
    // Threads opened or folded by hand; the rest follow startOpen (a
    // notification link opens them all).
    const [threads, setThreads] = useState(() => new Map())
    const listId = useId()
    const canComment = manage || post.comments_enabled

    const query = useClassworkQuery(`announcements/${post.id}/comments`, { enabled: open && count > 0 })
    const items = query.data?.items ?? []

    function setThreadOpen(id, value) {
        setThreads((current) => new Map(current).set(id, value))
    }

    const add = useClassworkMutation(
        ({ body }, url) => axios.post(`${url}/announcements/${post.id}/comments`, { body }),
        (data, { done }) => {
            done()
            setOpen(true)
        }
    )

    const reply = useClassworkMutation(
        ({ body, parentId, mention }, url) => axios.post(`${url}/announcements/${post.id}/comments`, { body, parent_id: parentId, mention }),
        (response, { done, rootId }) => {
            done()
            setReplying(null)
            // Show the new reply: open its thread and the reply it sits under.
            setThreadOpen(rootId, true)
            if (response?.data?.parent_id) setThreadOpen(response.data.parent_id, true)
        }
    )

    const remove = useClassworkMutation(
        (comment, url) => axios.delete(`${url}/announcements/${post.id}/comments/${comment.id}`),
        (data, comment) => {
            setRemovingId(null)
            setReplying((current) => current && containsComment(comment, current.target.id) ? null : current)
            toast.success(comment.parent_id ? 'Reply deleted' : 'Comment deleted')
        }
    )

    function startReply(target, rootId) {
        reply.reset()
        setReplying((current) => current?.target.id === target.id ? null : { target, rootId })
    }

    const replyForm = replying && (
        <div className="space-y-1">
            <CommentForm
                key={replying.target.id}
                compact
                autoFocus
                label={`Reply to ${authorName(replying.target)}`}
                placeholder={`Reply to ${authorName(replying.target)}…`}
                sendLabel="Send reply"
                pending={reply.isPending}
                // Suggest "@Name" of the author; the writer can remove it.
                mention={replying.target.author ? personName(replying.target.author) : null}
                onCancel={() => setReplying(null)}
                onSend={(body, done, mention) => reply.mutate({ body, parentId: replying.target.id, rootId: replying.rootId, mention, done })}
            />
            <ErrorNotice error={reply.error} />
        </div>
    )

    const state = {
        canComment,
        replyingId: replying?.target.id ?? null,
        startReply,
        replyForm,
        // A comment's replies start folded (open from a notification link);
        // a reply's start open.
        isOpen: (id, top) => threads.has(id) ? threads.get(id) : (top ? startOpen : true),
        setThreadOpen,
        onDelete: (target) => {
            setRemovingId(target.id)
            remove.mutate(target)
        },
        removingId,
        removing: remove.isPending,
    }

    return (
        <div className="space-y-3 border-t border-border px-4 py-3 sm:px-5">
            {count > 0 && (
                <button
                    type="button"
                    onClick={() => setOpen((value) => !value)}
                    aria-expanded={open}
                    aria-controls={listId}
                    className="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <MessageSquare className="size-4" aria-hidden="true" />
                    {count} class comment{count === 1 ? '' : 's'}
                    <span className="sr-only"> on {label}</span>
                    <ChevronDown className={cn('size-4 transition-transform', open && 'rotate-180')} aria-hidden="true" />
                </button>
            )}

            {open && count > 0 && (
                <div id={listId}>
                    {query.isPending && (
                        <p role="status" className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Loader2 className="size-4 animate-spin" aria-hidden="true" /> Loading comments…
                        </p>
                    )}
                    <ErrorNotice error={query.error} />
                    {items.length > 0 && (
                        <ul className="space-y-4" aria-label={`Comments on ${label}`}>
                            {items.map((comment) => (
                                <li key={comment.id}>
                                    <Thread comment={comment} top rootId={comment.id} state={state} />
                                </li>
                            ))}
                        </ul>
                    )}
                    <ErrorNotice error={remove.error} />
                </div>
            )}

            {canComment ? (
                <CommentForm
                    label={`Add a class comment on ${label}`}
                    placeholder={manage && !post.comments_enabled ? 'Reply (comments are off for students)…' : 'Add a class comment…'}
                    sendLabel="Send comment"
                    pending={add.isPending}
                    onSend={(body, done) => add.mutate({ body, done })}
                />
            ) : (
                <p className="text-xs text-muted-foreground">Your instructor turned off comments for this announcement.</p>
            )}

            <ErrorNotice error={add.error} />
        </div>
    )
}
