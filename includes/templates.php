<?php
/*
 * Message packets. Placeholders: {person} {business} {sender}
 * Each template works for both WhatsApp (body only) and Email (subject + body).
 */
function message_templates(): array {
    return [
        ['id'=>'intro','cat'=>'First contact','title'=>'Nice meeting you','subject'=>'Great meeting you, {person}',
         'body'=>"Hello {person}, it was great meeting you today at {business}. I'm {sender} from FieldPulse. I'd love to share how we can help your business grow. When would be a good time to talk?"],
        ['id'=>'intro_short','cat'=>'First contact','title'=>'Short introduction','subject'=>'Introduction from {sender}',
         'body'=>"Hi {person}, this is {sender}. We just spoke about {business}. Saving your number here. Feel free to message me anytime."],
        ['id'=>'brochure','cat'=>'First contact','title'=>'Sending details','subject'=>'Details you asked for',
         'body'=>"Hello {person}, as discussed, here are the details for {business}. Please go through them and tell me what you think. Happy to answer any questions."],
        ['id'=>'fu1','cat'=>'Follow-up','title'=>'Gentle follow-up','subject'=>'Following up on our conversation',
         'body'=>"Hello {person}, I'm following up on our last conversation about {business}. Have you had a chance to think about it? I'm happy to help with anything you need."],
        ['id'=>'fu2','cat'=>'Follow-up','title'=>'Second follow-up','subject'=>'Quick check-in',
         'body'=>"Hi {person}, just checking in. I know things get busy at {business}. Can we pick up where we left off? A quick 5 minute call is all it takes."],
        ['id'=>'fu3','cat'=>'Follow-up','title'=>'Final reminder','subject'=>'Last follow-up from {sender}',
         'body'=>"Hello {person}, this is my last follow-up for now. If you'd like to move ahead, just reply to this message and I'll take care of everything. If not, no problem at all. Thank you for your time."],
        ['id'=>'noresp','cat'=>'Follow-up','title'=>'No response yet','subject'=>'Did you get my last message?',
         'body'=>"Hi {person}, I tried reaching you earlier but couldn't connect. Please let me know a convenient time to talk and I'll call you then."],
        ['id'=>'meet','cat'=>'Meeting','title'=>'Request a meeting','subject'=>'Can we meet this week?',
         'body'=>"Hello {person}, could we meet this week to discuss {business}? I can visit you at your shop at a time that suits you. Please tell me a day and time."],
        ['id'=>'meet_confirm','cat'=>'Meeting','title'=>'Confirm meeting','subject'=>'Meeting confirmed',
         'body'=>"Hi {person}, confirming our meeting as agreed. Please let me know if anything changes. Looking forward to seeing you!"],
        ['id'=>'reschedule','cat'=>'Meeting','title'=>'Reschedule','subject'=>'Need to reschedule',
         'body'=>"Hello {person}, I'm sorry, I need to reschedule our meeting. Could you suggest another time that works for you? Thank you for understanding."],
        ['id'=>'demo','cat'=>'Offer','title'=>'Offer a demo','subject'=>'Free demo for {business}',
         'body'=>"Hello {person}, I'd like to offer you a free demo for {business}. It takes about 10 minutes and there is no obligation. Shall I arrange it?"],
        ['id'=>'offer','cat'=>'Offer','title'=>'Special offer','subject'=>'A special offer for {business}',
         'body'=>"Hi {person}, we have a special offer running this week that suits {business} well. Reply YES and I'll share the details right away."],
        ['id'=>'price','cat'=>'Offer','title'=>'Pricing details','subject'=>'Pricing for {business}',
         'body'=>"Hello {person}, as promised, here is the pricing for {business}. If you'd like a customised plan, tell me what you need and I'll prepare it for you."],
        ['id'=>'thanks','cat'=>'After meeting','title'=>'Thank you','subject'=>'Thank you, {person}',
         'body'=>"Hello {person}, thank you for your time today. It was a pleasure speaking with you. Please reach out if you have any questions about {business}."],
        ['id'=>'docs','cat'=>'After meeting','title'=>'Request documents','subject'=>'Documents needed',
         'body'=>"Hi {person}, to move ahead, please send me the required documents for {business}. Once I receive them I'll complete the next step right away."],
        ['id'=>'welcome','cat'=>'After meeting','title'=>'Welcome aboard','subject'=>'Welcome aboard, {person}!',
         'body'=>"Welcome aboard, {person}! We're delighted to start working with {business}. I'm your point of contact, so message me anytime for support."],
        ['id'=>'festival','cat'=>'Greetings','title'=>'Festival wishes','subject'=>'Warm wishes from {sender}',
         'body'=>"Warm wishes to you and your family, {person}! May this season bring great success to {business}."],
        ['id'=>'blank','cat'=>'Custom','title'=>'Write my own','subject'=>'',
         'body'=>""],
    ];
}

function fill_template(string $text, array $vars): string {
    return strtr($text, [
        '{person}' => $vars['person'] ?? '',
        '{business}' => $vars['business'] ?? '',
        '{sender}' => $vars['sender'] ?? '',
    ]);
}
