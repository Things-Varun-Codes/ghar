import { Maximize2, Repeat2 } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { formatInstant } from '@/lib/dates';
import { cn } from '@/lib/utils';
import MailDeleteMenu from '@/MiniApps/Mailbox/Components/MailDeleteMenu';
import MailMeta from '@/MiniApps/Mailbox/Components/MailMeta';
import { addressLine } from '@/MiniApps/Mailbox/lib/addressLine';
import AppCard from '@/Shell/Components/AppCard';
import HeartMark from '@/Shell/Components/HeartMark';
import MediaLightbox from '@/Shell/Components/MediaLightbox';
import type { MediaLightboxHandle } from '@/Shell/Components/MediaLightbox';
import type { Person } from '@/types/person';

export type PostcardItem = {
    id: number;
    note: string | null;
    image_url: string | null;
    prompt: string | null;
    posted_at: string;
    posted_at_human: string;
    read_at: string | null;
    is_unread: boolean;
    is_mine: boolean;
    sender: Person;
    recipients: Person[];
};

type Props = {
    message: PostcardItem;
    onDelete?: () => void;
    isFocused?: boolean;
};

const POSTMARK_DAY = { day: 'numeric', month: 'short' } as const;
const POSTMARK_YEAR = { year: 'numeric' } as const;

/* Every card is the same size, so a long note is cut short until asked for. */
function useOverflows(expanded: boolean) {
    const ref = useRef<HTMLDivElement>(null);
    const [overflows, setOverflows] = useState(false);

    useLayoutEffect(() => {
        const el = ref.current;

        if (!el || expanded) {
            return;
        }

        const check = () => setOverflows(el.scrollHeight > el.clientHeight + 1);
        check();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(check);
        observer.observe(el);

        return () => observer.disconnect();
    }, [expanded]);

    return { ref, overflows };
}

/* The picture on the front when there is one; on the back what was written, who it's to and the postmark. */
export default function PostcardCard({ message, onDelete, isFocused }: Props) {
    const lightboxRef = useRef<MediaLightboxHandle>(null);
    // The generator's size isn't fixed, so the lightbox takes it from the loaded picture.
    const [size, setSize] = useState<{ width: number; height: number }>();
    const imageUrl = message.image_url;
    const [showBack, setShowBack] = useState(imageUrl === null);
    const [expanded, setExpanded] = useState(false);
    const { ref: noteRef, overflows } = useOverflows(expanded);
    const recipientNames = message.recipients.map((r) => r.name).join(', ');
    const alt = message.prompt ?? 'A postcard';
    const from = message.is_mine
        ? 'your postcard'
        : `postcard from ${message.sender.name}`;

    return (
        <>
            <AppCard
                variant="list"
                base="mailbox-card"
                className={cn('mailbox-postcard', isFocused && 'focused')}
                // Focusable only when a link pointed here, so the list scroll can land on it.
                tabIndex={isFocused ? -1 : undefined}
                id={`mailbox-note-${message.id}`}
                data-id={message.id}
            >
                <div
                    className="mailbox-postcard-flip"
                    data-side={showBack ? 'back' : 'front'}
                >
                    {imageUrl !== null && (
                        <div
                            className="mailbox-postcard-face mailbox-postcard-front"
                            inert={showBack}
                        >
                            <button
                                type="button"
                                aria-label={`View ${from}, ${message.posted_at_human}, fullscreen`}
                                onClick={() => lightboxRef.current?.open(0)}
                                className="mailbox-postcard-image-button"
                            >
                                <img
                                    src={imageUrl}
                                    alt={alt}
                                    className="block h-full w-full object-cover"
                                    onLoad={(e) =>
                                        setSize({
                                            width: e.currentTarget.naturalWidth,
                                            height: e.currentTarget
                                                .naturalHeight,
                                        })
                                    }
                                />
                                <span
                                    aria-hidden="true"
                                    className="mailbox-postcard-expand"
                                >
                                    <Maximize2 size={16} strokeWidth={1.5} />
                                </span>
                            </button>
                        </div>
                    )}

                    {/* Tapping the paper turns a picture postcard back over; the button below does it by keyboard. */}
                    <div
                        className="mailbox-postcard-face mailbox-postcard-back"
                        data-expanded={expanded || undefined}
                        inert={!showBack}
                        onClick={
                            imageUrl !== null
                                ? () => setShowBack(false)
                                : undefined
                        }
                    >
                        <div className="mailbox-postcard-message">
                            <div
                                ref={noteRef}
                                className="mailbox-postcard-note"
                                data-clipped={
                                    (overflows && !expanded) || undefined
                                }
                            >
                                {message.note ?? (
                                    <span className="sr-only">
                                        Nothing written
                                    </span>
                                )}
                            </div>
                            <div className="mailbox-postcard-signoff">
                                {overflows && !expanded && (
                                    <button
                                        type="button"
                                        aria-expanded={false}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setExpanded(true);
                                        }}
                                        className="mailbox-postcard-read-all"
                                    >
                                        Read all
                                    </button>
                                )}
                                <span aria-hidden="true">
                                    — {message.sender.name}
                                </span>
                            </div>
                        </div>

                        {/* Who and when are read out under the card; this is only the look of them. */}
                        <div
                            className="mailbox-postcard-address"
                            aria-hidden="true"
                        >
                            <div className="mailbox-postcard-marks">
                                <span className="mailbox-postcard-stamp">
                                    <span className="mailbox-postcard-stamp-face">
                                        <HeartMark size={20} filled />
                                    </span>
                                </span>
                                <span className="mailbox-postcard-postmark">
                                    <svg
                                        viewBox="0 0 64 24"
                                        className="mailbox-postcard-cancel"
                                    >
                                        <path d="M0 4q8-4 16 0t16 0 16 0 16 0M0 12q8-4 16 0t16 0 16 0 16 0M0 20q8-4 16 0t16 0 16 0 16 0" />
                                    </svg>
                                    <span className="mailbox-postcard-postmark-ring">
                                        {formatInstant(message.posted_at, {
                                            intl: POSTMARK_DAY,
                                        })}
                                        <br />
                                        {formatInstant(message.posted_at, {
                                            intl: POSTMARK_YEAR,
                                        })}
                                    </span>
                                </span>
                            </div>
                            <p className="mailbox-postcard-to">
                                To{' '}
                                {addressLine(
                                    message.recipients.map((r) => r.name),
                                )}
                            </p>
                        </div>
                    </div>
                </div>

                <div className="mailbox-postcard-footer flex items-center justify-between gap-2">
                    <MailMeta
                        mail={message}
                        className="mailbox-hand-meta mailbox-postcard-meta"
                    />

                    <div className="flex flex-none items-center">
                        {imageUrl !== null && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setShowBack((v) => !v)}
                                className="mailbox-postcard-turn"
                            >
                                <Repeat2 aria-hidden="true" />
                                {showBack ? 'Turn back' : 'Turn over'}
                            </Button>
                        )}

                        {message.is_mine && onDelete && (
                            <MailDeleteMenu
                                noun="postcard"
                                label={`Actions for your postcard to ${recipientNames}, ${message.posted_at_human}`}
                                triggerClassName="mailbox-card-menu-square"
                                onDelete={onDelete}
                            />
                        )}
                    </div>
                </div>
            </AppCard>

            {imageUrl !== null && (
                <MediaLightbox
                    ref={lightboxRef}
                    media={[
                        {
                            kind: 'photo',
                            original: imageUrl,
                            ...size,
                            alt,
                            title: message.is_mine
                                ? 'Your postcard'
                                : `From ${message.sender.name}`,
                            subtitle: message.posted_at_human,
                        },
                    ]}
                />
            )}
        </>
    );
}
