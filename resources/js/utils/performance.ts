export function formatHandlingMode(mode?: string): string {
    if (mode === 'self_cs') return 'Adv + Balas Chat Sendiri';
    if (mode === 'dedicated_cs') return 'Pakai CS Khusus';
    return 'Pakai CS Tim Bersama';
}

export function handlingModeBadgeClass(mode?: string): string {
    if (mode === 'self_cs') return 'bg-purple-50 text-purple-700 ring-purple-600/20';
    if (mode === 'dedicated_cs') return 'bg-cyan-50 text-cyan-700 ring-cyan-600/20';
    return 'bg-indigo-50 text-indigo-700 ring-indigo-600/20';
}

export function roasBadgeClass(roas: number): string {
    if (roas >= 2.5) return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
    if (roas >= 1.5) return 'bg-amber-50 text-amber-700 ring-amber-600/20';
    return 'bg-rose-50 text-rose-700 ring-rose-600/20';
}

export function cogsTierBadgeClass(tier?: string): string {
    return tier === 'entry_dealer'
        ? 'bg-amber-100 text-amber-800'
        : 'bg-indigo-100 text-indigo-800';
}

export function cogsTierLabel(tier?: string): string {
    return tier === 'entry_dealer' ? 'Entry Dealer (Upline)' : 'Tagihan JD';
}

export function modalRoleLabel(isLeader?: boolean, isJuniorDealer?: boolean): string {
    if (isLeader) return 'Ketua Tim / Upline';
    return isJuniorDealer ? 'JD • Modal Sendiri' : 'Advertiser • Tagihan JD';
}

export function modalRoleBadgeClass(isLeader?: boolean, isJuniorDealer?: boolean): string {
    if (isLeader) return 'bg-amber-100 text-amber-800';
    return isJuniorDealer ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800';
}

export function resolveAdvertiserCogsInfo(
    bundle: any,
    team: any,
    advertiserUserId?: number | string | null
) {
    const advId = advertiserUserId ? Number(advertiserUserId) : 0;
    let isLeader = false;
    let isJuniorDealer = false;

    if (!advId) {
        isLeader = true;
    } else if (team) {
        const adv = (team.active_members || []).find((m: any) => Number(m.id) === advId);
        isLeader = adv?.pivot?.team_role === 'leader' || Number(team.leader_user_id) === advId;
        isJuniorDealer = !isLeader && Boolean(adv?.pivot?.is_junior_dealer);
    }

    const usesJdCogs = !isLeader;
    const tier = usesJdCogs ? 'junior_dealer' : 'entry_dealer';
    const tierShort = usesJdCogs ? 'Tagihan JD' : 'Entry Dealer';
    const tierLabel = isLeader
        ? 'Entry Dealer • Ketua Tim'
        : (isJuniorDealer ? 'Junior Dealer • Modal Sendiri' : 'Tagihan JD • Advertiser');

    const cogs = bundle
        ? (usesJdCogs
            ? Number(bundle.junior_dealer_cogs || bundle.cogs_price || 0)
            : Number(bundle.entry_dealer_cogs || bundle.cogs_price || 0))
        : 0;

    return {
        cogs,
        tier,
        tierShort,
        tierLabel,
        isLeader,
        isJuniorDealer,
    };
}

