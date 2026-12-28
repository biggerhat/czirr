/** Word guess (a five-letter word in six tries): the word list, the daily pick and the colouring of a guess. */

export type Mark = 'hit' | 'near' | 'miss';

export const ANSWERS =
    `about above actor adult after again agree ahead alarm album alert alive allow alone along among angel anger angry apple april arrow aside asked avoid awake
award aware baker beach beard beast began begin being below bench berry bible birth black blade blame blank blind block blood board boast boots bound brain brand brave bread
break brick bride brief bring broad broke brown brush build built bunch cabin candy carry catch cause chain chair chalk charm chart chase cheap check cheek cheer chess chest
chief child chill chose civil claim class clean clear clerk click cliff climb clock close cloth cloud coach coast color cough could count court cover craft crane crash crazy
cream crowd crown cycle daily dance dairy death delay depth dirty doing donut doubt dozen draft drama drank dream dress dried drink drive eager early earth eight elbow elder
empty enjoy enter equal error event every exact exist extra faint fairy faith false fancy fault feast fence fever fiber field fifth fifty fight final first flame flash fleet
float flood floor flour fluid focus force forth found frame fresh front fruit funny gauge giant given glass globe glove going grace grade grain grand grant grape grass great
green greet group grown guard guess guest guide habit happy heart heavy hello honey honor horse hotel house human humor ideal image index inner issue ivory jelly jewel joint
judge juice jumbo kayak knife knock known label large laser later laugh layer learn least leave legal lemon level light limit linen liver lobby local logic loose lucky lunch
magic major maple march match maybe mayor meant medal melon mercy metal meter might minor mixed model money month moral motor mount mouse mouth movie music naive nanny nerve
never newly night noise north noted novel nurse ocean offer often olive onion opera orbit order other otter ought paint panda panel paper party pasta patch pause peace peach
pearl pedal phase phone photo piano piece pilot pizza place plain plane plant plate plaza point polar porch pound power press price pride prime print prize proof proud pupil
puppy queen quick quiet quilt quite quote radio raise rally ranch range rapid ratio reach ready realm rebel refer relax reply rider ridge right rival river roast robin robot
rocky rough round route royal rugby ruler rural salad sauce scale scarf scene scoop score scout screw sense serve seven shade shake shall shape share shark sharp sheep sheet
shelf shell shift shine shirt shoes shoot shore short shown sight silly since sixth sixty skate skill skirt sleep slice slide small smart smell smile smoke snack snail snake
snowy solar solid solve sorry sound south space spare speak speed spell spend spice spoon sport spray squad stack staff stage stair stamp stand stare start state steam steel
steep stick still stone stood store storm story stove straw study stuff style sugar suite sunny super sweet swept swift swing sword table taken taste teach teddy teeth thank
theme there thick thing think third those three threw throw thumb tiger tight tired title toast today token tooth topic torch total touch tough towel tower toxic trace track
trade trail train treat trend trial tribe trick truck truly trunk trust truth twice twist uncle under union unity until upper upset urban usual valid value vapor video visit
vital vivid vocal voice waist waste watch water wheat wheel where which while white whole whose widow width woman world worry worth would wound wrist write wrong yacht young
youth zebra`.split(/\s+/);

/** The same word for everybody on a given local date (YYYY-MM-DD). */
export function dailyWord(dateIso: string): string {
    let h = 2166136261;
    for (let i = 0; i < dateIso.length; i++) {
        h ^= dateIso.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return ANSWERS[(h >>> 0) % ANSWERS.length];
}

export function randomWord(random: () => number = Math.random): string {
    return ANSWERS[Math.floor(random() * ANSWERS.length)];
}

/** Colour a guess: green letters are in place, yellow are in the word elsewhere (each letter counted once). */
export function markGuess(guess: string, answer: string): Mark[] {
    const marks: Mark[] = new Array(guess.length).fill('miss');
    const left: Record<string, number> = {};
    for (let i = 0; i < answer.length; i++) {
        if (guess[i] === answer[i]) marks[i] = 'hit';
        else left[answer[i]] = (left[answer[i]] ?? 0) + 1;
    }
    for (let i = 0; i < guess.length; i++) {
        if (marks[i] === 'hit') continue;
        if (left[guess[i]]) {
            marks[i] = 'near';
            left[guess[i]]--;
        }
    }
    return marks;
}
