import type { CampaignOffer } from '@/api/types'
import { formatText } from '@/locale/messages'
import { tr } from '@/locale/tr'

/** The offer as one short phrase, e.g. "%15 indirim" or "3 al 2 öde" (D-92). */
export function offerText(offer: CampaignOffer): string {
  if (offer.type === 'percent' && offer.percent !== null) {
    return formatText(tr.offerSummary.percent, { percent: offer.percent })
  }

  if (offer.type === 'buy_x_pay_y' && offer.buy !== null && offer.pay !== null) {
    return formatText(tr.offerSummary.buyXPayY, { buy: offer.buy, pay: offer.pay })
  }

  return tr.offerTypes.none
}
