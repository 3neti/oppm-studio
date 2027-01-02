from reportlab.pdfgen import canvas
from reportlab.lib.pagesizes import A4,A3,landscape
from reportlab.pdfbase import pdfmetrics as fm
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.lib.colors import HexColor
from reportlab.lib.styles import ParagraphStyle
from reportlab.platypus import Paragraph
from pypdf import PdfReader,PdfWriter,Transformation
from pathlib import Path
import io
for key,fn in [('R','Arimo-Regular'),('B','Arimo-Bold'),('I','Arimo-Italic')]:
 fm.registerFont(TTFont(key,'../../public/fonts/oppm/'+fn+'.ttf'))
for key,fn in [('G','Georgia'),('GI','Georgia Italic')]:
 fm.registerFont(TTFont(key,'/System/Library/Fonts/Supplemental/'+fn+'.ttf'))
fm.registerFontFamily('R',normal='R',bold='B',italic='I',boldItalic='B')
ink='#123D35';teal='#076C5C';light='#E6F3EC';mint='#A6EDCD';grey='#45615D';line='#B4CFC4';orange='#FFC28D';rust='#93420D';white='#FFFFFF'
W,H=A4;L=43;D=W-2*L
def box(x,y,w,h,col):
 c.setFillColor(HexColor(col));c.rect(x,H-y-h,w,h,stroke=0,fill=1)
def txt(x,y,s,f='R',z=11,col=ink,align='left'):
 c.setFillColor(HexColor(col));c.setFont(f,z)
 getattr(c,dict(left='drawString',right='drawRightString',mid='drawCentredString')[align])(x,H-y,s)
def rule(x,y,X,Y,col=line,t=.7):
 c.setLineWidth(t);c.setStrokeColor(HexColor(col));c.line(x,H-y,X,H-Y)
def dot(x,y,i,r=10):
 c.setFillColor(HexColor(teal));c.circle(x,H-y,r,fill=1,stroke=0);txt(x,y+r*.36,str(i),'B',r*1.12,white,'mid')
def para(x,y,s,w=D,size=12,leading=17,font='R',color=ink):
 p=Paragraph(s,ParagraphStyle('p',fontName=font,fontSize=size,leading=leading,textColor=HexColor(color),splitLongWords=False))
 h=p.wrap(w,1000)[1];p.drawOn(c,x,H-y-h);return h
def writepdf(writer,name,t):
 writer.add_metadata({'/Title':t,'/Author':'3neti R&D OPC'});writer.write(name+'.pdf')
def sheet(day):
 global c,W,H
 W,H=landscape(A3)
 buf=io.BytesIO();c=canvas.Canvas(buf,pagesize=(W,H));box(0,0,W,54,ink)
 txt(29,34,'The First 100 Orders','G',22,white);txt(W-25,33,f'DAY {day} OF 30    /    SIMULATION     •     PRESENTER’S COPY','B',12,mint,'right')
 # Scale the original A3 sheet as a vector object. All markers sit outside its grid.
 sc=1.07;left=6;top=36
 X=lambda v:left+v*sc
 Y=lambda v:top+v*sc
 for i,y,side in [(1,84,0),(2,603,1),(3,583,1),(4,192,0),(5,389 if day==14 else 400,0),(6,389 if day==14 else 400,1),(7,657,0)]:
  a=X(873 if side else 20);b=X(850 if side else 42);v=Y(y)
  rule(a,v,b,v,teal,1.6);dot(a,v,i,10.4)
 box(961,72,W-978,704,light);txt(977,97,'READ IN THIS ORDER','B',11,teal)
 notes14=['100 paid orders by Day 30. Spending limit $5,000.','24 paid versus 40 expected today. Gap of 16.','30 of 50 replies on time. Target 45 of 50.','All 8 launch tasks complete. 9 of 16 tasks overall.','Risk A. No afternoon cover. Reply target at risk.','Ben covers Days 15–21. Ana reviews on Day 21.','76 orders in 16 days. Review coverage before changing spend.']
 notes21=['100 paid orders by Day 30. Spending limit $5,000.','49 paid to date. No Day 21 target shown.','45 of 50 replies on time. The team met its target.','11 of 16 tasks complete. Afternoon shift covered.','Risk B. Check for failed payments. Loss unknown.','Ana leads the check. Cara advises. Report on Day 23.','51 orders in 9 days. Need 5.7 per day. Recent pace 3.6.']
 for i,(a,b) in enumerate(zip(['WIG','Score','Lead measure','Execution','Risk','Accountability','Forecast'],notes14 if day==14 else notes21)):
  y=126+i*87;dot(986,y,i+1,9);txt(1003,y+4,a,'B',13);para(977,y+16,b,177,11.7,15)
 rule(976,722,1155,722);para(977,730,'Spending to date is unknown. No funding request is recorded.',176,10.5,13,'B',rust)
 txt(50,805,'BOARD QUESTION','B',11,teal);txt(192,805,('Will we keep the current plan until the Day 21 review?' if day==14 else 'What evidence from Day 23 would justify a change of plan?'),'G',15)
 txt(W-27,805,'3neti R&D OPC','B',10,grey,'right');c.showPage();c.save()
 a=PdfReader(io.BytesIO(buf.getvalue())).pages[0];b=PdfReader('../marketing-m2/day-'+str(day)+'.pdf').pages[0]
 # Put the original beneath the margin annotations.
 a.merge_transformed_page(b,Transformation().scale(sc*1000/float(b.mediabox.width)).translate(left,H-top-sc*1000*float(b.mediabox.height)/float(b.mediabox.width)),over=False)
 w=PdfWriter();w.add_page(a);writepdf(w,'Day-'+str(day)+'-Annotated-A3','The First 100 Orders | Day '+str(day))
for d in [14,21]:sheet(d)
W,H=A4
c=canvas.Canvas('base.pdf',pagesize=A4);c.setTitle('The One-Page Execution Map')
n=0;y=0;names=['The One-Page Execution Map']
def page(topic,title,lead):
 global n,y
 if n:
  print(n,round(y));c.showPage()
 n+=1;names.append(title);c.bookmarkPage('p'+str(n));c.addOutlineEntry(title,'p'+str(n))
 txt(L,37,'OPPM Studio','B',14);txt(W-L,37,topic.upper(),'B',9,teal,'right');rule(L,49,W-L,49)
 rule(L,796,W-L,796);txt(L,815,'3neti R&D OPC     /     THE ONE-PAGE EXECUTION MAP','B',8.5,grey);txt(W-L,815,f'{n:02}   /   20','B',9,teal,'right')
 y=69;y+=para(L,y,title,D,28.5,33,'G')+12;y+=para(L,y,lead,D,15,20.6,'G',teal)+17
def p(s):
 global y
 y+=para(L,y,s)+12
def h(s):
 global y
 y+=5;txt(L,y+15,s,'G',16.7);y+=25
def row(a,b,z=115,k=11.8):
 global y
 rule(L,y,W-L,y);y+=10
 if isinstance(a,int):dot(L+12,y+10,a);a=''
 y+=max(para(L,y,a,z-10,11.5,15,'B',teal),para(L+z,y,b,D-z,k,k*1.38))+11
def note(s):
 global y
 y+=6;box(L,y,3,38,teal);y+=para(L+15,y,s,D-18,13.7,18.5,'G',teal)+15
def table(cols,rows):
 global y
 for i,r in enumerate(rows):
  if not i:box(L,y,D,26,light)
  x=L;y+=6;highest=0
  for j,(a,b) in enumerate(zip(cols,r)):
   highest=max(highest,para(x+6,y,b,a-12,10.7,14,'B' if not i or not j else 'R'));x+=a
  y+=highest+6;rule(L,y,W-L,y)
 y+=14
def link(url,t):return f'<link href="{url}" color="{teal}"><u>{t}</u></link>'
home='https://oppm-studio.3neti.com/'
# 1
n=1;box(0,0,W,H,ink);txt(L,44,'OPPM Studio','B',16,white);txt(W-L,44,'TECHNICAL WHITE PAPER     /     01','B',9,mint,'right');rule(L,61,W-L,61,teal)
txt(L,135,'PLANNING     /     EXECUTION     /     MANAGEMENT REPORTING','B',10,mint)
txt(L,214,'The One-Page','G',55,white);txt(L,277,'Execution Map','G',55,white)
para(L,318,'How to practice the four disciplines of execution and present a live management report from the same sheet.',D-24,20,27,'G',mint)
txt(L,462,'THE FIRST 100 ORDERS     /     DAY 14     /     SIMULATION','B',10,mint)
for j,(a,b,v) in enumerate([('Launch tasks','8 of 8',1),('Paid orders at the checkpoint','24 of 40',.6)]):
 t=504+j*62;txt(L,t,a,'R',14,white);txt(W-L,t,b,'B',14,white,'right');box(L,t+10,D,10,'#43655E');box(L,t+10,D*v,10,mint if j==0 else orange)
txt(L,688,'On schedule.','G',32,white);txt(257,688,'Off target.','GI',32,mint)
txt(L,727,'One page. One goal. Everyone accountable.','B',14,white)
txt(L,757,'Rehearse the Day 14 board presentation online','B',13,mint)
rule(L,761,L+286,761,mint)
c.linkURL(home+'publications/day-14',(L,H-765,L+310,H-739),relative=0)
rule(L,776,W-L,776,teal);txt(L,800,'3neti R&D OPC','B',11,white);txt(W-L,800,'Includes the OPPM Presentation Protocol','R',11,mint,'right')
# 2
page('Executive abstract','One sheet for three conversations','The page a team works from can also be the page its leader hands to the board. That only works if the page can explain both the work and the result.')
p('On Day 14, Ana Reyes can truthfully report that her team opened its store on time. She can also report that sales are 16 orders behind plan. The board needs both facts, the significance of the gap and a reason to believe the next action is worth taking.')
h('The proposition')
p('The One-Page Project Manager (OPPM) is a practical way to practice FranklinCovey’s four disciplines of execution when a team needs to coordinate interdependent work and explain its results. A single view lets a director trace a missed target to an operating measure, a risk and a named owner. The same trace helps the team decide what to do tomorrow.')
row('Plan','Agree on a measurable outcome, a date, constraints and the work that might influence the outcome. Record the baseline before reporting progress.')
row('Execute','Record actuals as work happens. Compare the result with the dated target, ask which assumption needs testing and make a short commitment.')
row('Report','Hand out the same dated page. Explain material changes, state what remains unknown and finish with the decision or next review.')
h('How to use this paper')
p('Pages 3–8 explain the method. Put the annotated sheet on page 9 beside the guide on page 10. Pages 11–16 rehearse three conversations and the follow-up. Pages 17–20 cover organizational use, paper practice, checks and sources.')
note('The First 100 Orders is fictional. The figures illustrate the method. They do not establish that any tool improves sales or outperforms other methods.')
# 3
page('Foundations   /   The four disciplines','What each discipline asks of the page','A plan can show every assignment and still leave the team unable to say whether it is winning. Start by deciding what the sheet must make visible.')
p('Clark and Mick Campbell describe a one-page approach to communicating project essentials and tracking progress [1]. FranklinCovey’s The 4 Disciplines of Execution® (4DX®) describes a practice for maintaining focus and following through [2]. The mapping below is our application of those ideas.')
row('1   Focus','<b>Decide what must change.</b> Put one primary Wildly Important Goal (WIG) at the top. Ana’s team needs 100 paid orders. Opening the store gives people the opportunity to buy.')
row('2   Lead measures','<b>Choose a behavior the team can influence.</b> Ben can change how quickly sales responds. The team expects timely replies to help buyers decide. They still need evidence for that expectation.')
row('3   Scoreboard','<b>Make the comparison easy.</b> Display the actual result, the expected result as of today and the final destination. Beside those, show the behavior the team is testing.')
row('4   Accountability','<b>Meet at a regular interval.</b> Start with the promise made last time. Check the evidence, identify the obstacle and agree on a new action with a date. A role in a matrix alone cannot do that.')
h('Why the speaking order changes')
p('The team selects a lead measure before designing its scoreboard. A board member listening to a report needs the score immediately after the goal. The seven-stop route on page 10 changes the order of the briefing while preserving the four disciplines above.')
note('An agenda, a pencil and an A3 printout are enough to run this review.')
# 4
page('Design   /   The destination','Write the WIG before scheduling work','“Open the store” is a milestone. “Grow paid orders from zero to 100 by Day 30 within $5,000” gives Ana a result she can defend at a review.')
table([116,180,D-296],[['Field','The store’s agreement','Question for the presenter'],['Starting point','0 paid orders on Day 1','What count did we start from?'],['Result','100 paid orders','Does the unit mean orders, unique customers or revenue?'],['Deadline','End of Day 30','When do we close the ledger?'],['Checkpoint','40 orders by Day 14','What would make us intervene early?'],['Constraint','$5,000 spending limit','Can we show spending to date?']])
rule(L+5,y+27,W-L-5,y+27,teal,1.5)
for ratio,day,target in [(0,1,'Start'),(6/29,7,'Open'),(13/29,14,'40 orders'),(20/29,21,'Review'),(1,30,'100 orders')]:
 a=L+6+(D-12)*ratio;align='left' if day==1 else 'right' if day==30 else 'mid';txt(a,y+14,'Day '+str(day),'B',10.5,ink,align);txt(a,y+47,target,'R',10.4,teal,align);c.setFillColor(HexColor(teal));c.circle(a,H-y-27,4,fill=1,stroke=0)
y+=64
h('Choose one outcome for this sheet')
p('This paper recommends one primary WIG per sheet. A team with several organizational priorities can choose the result this project owns and name its contribution to the others. Split the report when two outcomes have different decision makers, deadlines or corrective actions.')
h('Agree on the counting rules')
p('For a real store, Dan could count each distinct order ID once when payment clears. The team must agree how to handle cancellations, refunds, test purchases and time zones. Write the rule beside the ledger and summarize any change on the report.')
p('The case supplies totals without transaction records. Those accounting conventions are examples for adoption. They cannot be verified from the simulation.')
note('Ask the sponsor to complete this sentence before approval. “On the due date, we will know we succeeded because we can show …”')
# 5
page('Design   /   The compass','A scoreboard needs a direction','The WIG gives the destination. The scoreboard acts as a compass when it tells the team where it stands, which way performance is moving and when to intervene.')
table([142,96,112,D-350],[['Day 14 measure','Actual','Reference','Reading'],['Launch tasks','8 finished','8 due by Day 7','Opening work complete'],['Same-day replies','30 of 50','45 of 50','15 replies short'],['Paid orders','24','40 by Day 14','16 orders short'],['Final goal','24 so far','100 by Day 30','76 still needed'],['Spending','Unknown','$5,000 ceiling','Ask for the ledger']])
for j,(label,v) in enumerate([('Orders vs. Day 14 plan',.60),('Orders vs. Day 30 goal',.24)]):
 t=y+14+j*21;txt(L,t,label,'B',10.8);box(L+156,t-8,D-205,8,light);box(L+156,t-8,(D-205)*v,8,teal);txt(W-L,t,str(round(100*v))+'%','B',11,teal,'right')
y+=53
h('Read the denominator aloud')
p('The reply bar reaches 30 of the targeted 45 replies, or 66.7% of the target. The service rate is 30 ÷ 50, or 60% of qualified inquiries. The target rate is 45 ÷ 50, or 90%. The gap is 30 percentage points. Each calculation answers a different question.')
h('Read the date aloud, too')
p('The order bar is 24% of the final goal. Against the interim plan, 24 ÷ 40 equals 60% attainment. The board needs the checkpoint comparison to judge timeliness. The store’s page prints the checkpoint in Summary &amp; Forecast, so read that line with the bar.')
p('For a higher-is-better measure, calculate variance as actual minus expected. Reverse the interpretation for costs or defects. Where a baseline is missing, show “unknown” and identify the person who will verify it.')
note('Cover the task grid. Can a colleague still say what is behind, by how much and as of when?')
# 6
page('Measurement   /   Evidence','Separate effort, behavior and results','When a director asks whether the team is executing, three different kinds of evidence belong in the answer.')
row('Work completed','<b>Did we deliver the planned work?</b> Preparing reply templates is a task. Test completion by checking that sales can use the approved replies. A filled square records the team’s completion judgment.')
row('Lead measure','<b>Did we perform a behavior likely to help?</b> Count the share of qualified inquiries answered the same day. Ben can change shift coverage. A useful lead measure must also plausibly predict the outcome [3].')
row('Lag measure','<b>Did the desired result occur?</b> Count paid orders from the ledger. A customer may buy without asking a question, and an inquiry can produce no sale. Keep those units distinct.')
h('A working specification for the reply measure')
p('<b>Population.</b> For each week, count all genuine purchase inquiries that request a response. Agree in advance how to identify duplicates and exclude spam. Use the actual number received. Each simulated week happens to contain 50.')
p('<b>Numerator.</b> Count qualifying inquiries that received a substantive reply by the end of the same local business day. Set the cutoff and after-hours rule before measuring. If there were no inquiries, report “no observations.”')
p('<b>Owner and check.</b> Ben records the times. Ana samples conversations for useful answers so a fast automated acknowledgment alone cannot earn credit.')
note('Test the hypothesis over repeated periods. Keep it under review if response times improve while paid orders do not.')
# 7
page('Traceability   /   Reading the grid','Trace a result back to an owner','Start with the missed number. Move from the scoreboard to the supporting objective, then across the task and risk rows to the people who can act.')
h('Follow the reply measure through the Day 14 sheet')
row('Objective G2','The lower-left label sets the target at 45 same-day replies per 50 qualified inquiries. G4 names the outcome of 100 paid orders. A change in G2 may influence G4.')
row('Task 9','Ben logs inquiries and reply times. Seven completed periods cover Days 8–14. The remaining outlined squares run to Day 30. An open objective circle is consistent with work still underway.')
row('Risk A','The first risk marks an unanswered afternoon inbox as a direct threat to G2 and an indirect threat to G4. A solid risk circle means direct impact. An outline means indirect impact. Neither symbol indicates completion.')
row('Role columns','Read the names below the grid before interpreting the letters. Column A identifies Ana. An A inside a cell means accountable. On risk A, Ben is responsible, Ana accountable, Dan consulted and Cara informed.')
row('Task 12','Ben’s new shift occupies Days 15–21. A commitment has a date on the timeline and a test on the scoreboard. Ana and Ben will compare reply rates and orders on Day 21.')
h('Explain a filled circle precisely')
p('On a task row, the circle shows which objective the work supports. In this implementation it fills when the row’s scheduled squares are complete. The work may be finished while the commercial result remains uncertain.')
note('Before presenting, point to a risk circle and a task circle. Can the team explain why the two symbols have different meanings?')
# 8
page('Reporting   /   Time and evidence','Protect the baseline. Date the actuals. Show the forecast.','A live report changes as evidence arrives. A board must still be able to tell what the team originally promised and what it knew at each review.')
table([105,195,D-300],[['Record','Day 14','Day 21'],['Baseline','40 paid orders by Day 14','100 by Day 30. No separate Day 21 target is supplied.'],['Actual','24 paid orders','49 paid orders'],['Variance','24 − 40 = −16 orders','No dated variance available'],['Required pace','76 ÷ 16 = 4.75 per day','51 ÷ 9 = 5.67 per day'],['Outlook','A higher reply rate is a hypothesis to test.','At the last week’s pace the store would finish near 81.']])
h('Three controls that protect credibility')
p('<b>Record the cutoff.</b> Reconcile the ledger before updating the sheet. If sales and cost figures close at different times, label each cutoff. If a measure is stale, say how old it is.')
p('<b>Preserve the prior report.</b> Save a dated print or PDF before changing the working copy. If the sponsor revises a target, retain the original, the revised target, the date and the reason.')
p('<b>Separate a projection from a promise.</b> The required pace answers what it would take to hit the goal. The forecast answers what might happen under stated assumptions. A credible projection can fall short of the promise.')
note('Never invent a checkpoint by dividing the final goal evenly across the calendar. The store did not open until Day 7.')
# 9
page('Presenter’s copy   /   Day 14','The annotated OPPM','Start at 1 in the header. Move to 2 and 3 in the lower-right dashboard. Return to the grid only after the audience knows the score.')
map_y=y
y+=D*W/H+7
y+=para(L,y,'Figure 1. The First 100 Orders, Day 14 of 30. The numbered markers and side notes are a teaching overlay on the original OPPM Studio export [4]. Print the A3 copy for the meeting.',D,10.5,14,'R',grey)+14
h('How to use the sheet at the table')
p('Give everyone the same dated sheet. Follow the numbered stops with a pen. Pause on the score before explaining it.')
p('The bottom question is a proposed discussion point. On an ordinary printout, add the seven numbers by hand.')
note('Try the route once without the guide. A listener should be able to repeat the goal, the shortfall and the next commitment.')
# 10
page('Presenter’s guide   /   Read beside the map','The OPPM Presentation Protocol','Our seven-stop briefing adapts 4DX for a management review. Give directors the dated sheet. Use the numbered copy to guide your remarks.')
for j,(label,body) in enumerate([
('WIG · Project objective','“As of Day 14, our goal is still 100 paid orders by Day 30 within $5,000.” Name the unit, deadline and constraint.'),
('Score · Paid orders and Progress','“We have 24 paid orders. We planned for 40 by today, so we are 16 short.” Point to the dashboard, then the dated checkpoint in the summary.'),
('Lead measure · Same day / 50','“We replied that day to 30 of 50 qualified inquiries. That is 60% against a 90% target.” Explain the denominator before discussing causes.'),
('Execution · Rows 1–8 and 11','“All eight launch tasks are complete. The checkpoint review makes nine tasks complete overall.” Explain why the two totals differ.'),
('Risk · Row A and Follow-up','“Nobody covers the afternoon inbox. That puts replies at risk. We do not know how many orders this cost us.” Say what evidence is missing.'),
('Accountability · Role cells and task 12','“Ben will cover afternoons on Days 15–21. I will review replies and orders with him on Day 21.” Ana speaks as the person accountable.'),
('Forecast and decision · Bottom lines','“We need 76 more orders in 16 days. I recommend testing coverage before changing spending.” Label this as a recommendation and invite a decision.')],1):
 row(j,'<b>'+label+'</b><br/>'+body,36,11.4)
note('Start with the goal. Read the scoreboard. Explain the gap. Establish accountability. Ask for a decision.')
# 11
page('Presenter’s guide   /   Executive briefing','The 60-second briefing','Ana is speaking to her immediate superior. The manager has the Day 14 sheet and needs to know which action deserves support.')
h('A rehearsal script for Ana')
speech=[
'“Our target is 100 paid orders by Day 30, within $5,000. Today is Day 14. We have 24 orders against 40 planned. We’re 16 short.',
'We finished the eight launch tasks on schedule. But we answered only 30 of 50 qualified inquiries the same day. Our target was 45. Nobody covers afternoons.',
'Ben will take the afternoon shift for seven days. On Day 21, he and I will check how many customers got a same-day reply and how many orders we received. We don’t yet know whether quicker replies will lift sales.',
'We need 76 more orders in 16 days. Spending to date is missing from this sheet. I recommend we verify it before considering more advertising. Can we proceed with the coverage test?”']
for s in speech:y+=para(L+15,y,s,D-29,13.6,19,'G')+12
h('If the manager interrupts')
row('“Are we within budget?”','“I can confirm the $5,000 limit. I need Dan’s reconciled spending figure before I can answer.” The presenter must not imply that the entire budget is still available.')
row('“Will this recover the gap?”','“We can commit to coverage. Sales are uncertain. We will compare both numbers on Day 21.” Name the next evidence the manager will receive.')
note('The final question is a proposed request for direction. Record the actual response on the working copy before leaving.')
# 12
page('Presenter’s guide   /   Board of directors','The five-minute board report','The board has one page. Follow the numbered stops below. Pages 13–14 give Ana’s words. Allow time for directors to read the figures, challenge the proposal and respond.')
for a,b in [
('0:00–0:30','<b>1  ·  Establish the mandate.</b> Identify Ana, the Day 14 cutoff, the goal of 100 by Day 30 and the $5,000 limit. Ask whether the mandate has changed since the last review.'),
('0:30–1:15','<b>2  ·  Give the result.</b> Point to 24 in the dashboard and 40 in the Progress line. Say “16 short.” Distinguish the shortfall at this checkpoint from the 76 orders remaining to the finish.'),
('1:15–2:00','<b>3–4  ·  Explain the discrepancy.</b> Read the reply measure, then point to completed launch rows. Show task 9. The team logged response times every day, yet 20 of 50 inquiries missed the cutoff.'),
('2:00–3:00','<b>5  ·  Identify the exceptions.</b> Explain the coverage gap and the pending checkout risk. Neither establishes lost sales. Report that spending is unverified. Ask Dan for a reconciled figure before a spending decision.'),
('3:00–4:00','<b>6  ·  Name the commitment.</b> Point to Ben’s R and Ana’s A. Identify the seven-day shift and the evidence they will bring back. Let a director challenge whether the team can staff it.'),
('4:00–5:00','<b>7  ·  Put the choice to the board.</b> The required pace is 4.75 orders per day. Recommend trying afternoon coverage within the existing mandate. Ask whether the board wants an earlier exception report or further evidence.')]:
 row(a,b,99,11.65)
h('Close the record')
p('Read back any direction, the person who accepted it and the due date. If the board defers the decision, record what information is missing. Keep the dated copy with the meeting record.')
# 13
def cue(time,stop,where,words):
 global y
 rule(L,y,W-L,y);y+=18
 txt(L,y,time,'B',11,teal);txt(L+100,y,stop+'   /   '+where,'B',11,grey)
 y+=10
 for line in words:
  y+=para(L,y,line,D,12.6,17.6,'G')+11
page('OPPM Presentation Protocol   /   Day 14     1 of 2','Ana’s board presentation','The First 100 Orders  ·  Day 14 of 30  ·  Simulation. Read the opening aloud, then pause so directors can find each figure on their copy.')
cue('0:00–0:30','1','Project objective',[
'“Good morning. I’m Ana Reyes, project leader for The First 100 Orders. Today is Day 14. We set out to grow our online store from zero to 100 paid orders by Day 30, with a spending limit of $5,000.',
'Has anything changed in that mandate since our last review?”'])
cue('0:30–1:15','2','Dashboard and Progress',[
'“Please look at Paid orders in the lower right. We have 24. The bar compares that with our final goal of 100. To see where we should be today, look at the Progress line just below it. We planned for 40.',
'That puts us 16 orders behind today’s plan. We’ve reached 60% of our checkpoint and 24% of our final goal. We still need 76 orders in the next 16 days.”'])
cue('1:15–2:00','3–4','Same day / 50 and task rows 1–9, 11',[
'“During Days 8 through 14, we received 50 qualified inquiries. We aimed to answer 45 on the day they arrived. We answered 30. That’s 60% against a 90% target. Twenty inquiries missed the same-day cutoff.',
'Now look at the first eight rows. We finished every launch task on time. The checkpoint review brings us to nine completed tasks. Row 9 shows we’ve been logging response times. Those records tell us where service fell short. They don’t tell us how many sales we lost.”'])
note('Pause at the grid. Can everyone see how the launch stayed on schedule while orders fell behind?')
page('OPPM Presentation Protocol   /   Day 14     2 of 2','The decision before the board','Use the risk rows to explain what the team knows. Give directors time to question the recommendation before recording their response.')
cue('2:00–3:00','5','Risks A–C and the spending limit',[
'“Nobody covers afternoon inquiries. That leaves customers waiting. Cara is also checking failed payments before each review. We can see the 16-order gap, but we can’t yet attribute it to either issue.',
'The $5,000 figure is our ceiling. Spending to date is missing from this report. I’ll ask Dan to reconcile it before we consider changing our advertising budget.”'])
p('<b>Director:</b> “Why wait to buy more advertising?”  <b>Ana:</b> “We could pay for more inquiries than we can answer promptly. I recommend testing coverage first.”')
cue('3:00–4:00','6','Risk A role cells and task 12',[
'“Ben is responsible for afternoon coverage from Day 15 through Day 21. I’m accountable. On Day 21 we’ll bring back the number of qualified inquiries, how many received same-day replies and how many paid orders we recorded.',
'We’ll compare the reply rate with 90% and check whether orders are catching up. If replies improve but orders still lag, we’ll examine where customers drop out of checkout.”'])
cue('4:00–5:00','7','Summary & Forecast',[
'“We need 76 more orders in 16 days. That’s 4.75 a day. We’ve averaged 1.71 a day over the first 14 days, including launch preparation. I can’t promise we’ll reach 100.',
'Do you support the seven-day coverage test within our existing spending limit, with a review on Day 21? Would you like an earlier report if performance slips?”'])
note('Wait for the answer. Read back the decision, owner and date. If deferred, record the evidence the board needs.')
# 15
page('Presenter’s guide   /   Weekly team meeting','The 15-minute accountability meeting','At the Day 21 review, give the first substantive answer to Ben. The board heard the commitment. Now the team needs to know if it was kept.')
row('0–3 minutes','<b>Ana states the WIG. Ben reports back.</b> “I covered afternoons on Days 15–21.” Check the recorded commitment and task 12. Ask what happened on any day that could not be covered.')
row('3–6 minutes','<b>Read the compass together.</b> Ben reports 45 timely replies out of 50. Dan reports 49 cumulative orders, up 25. Confirm the reply window is seven days and the order count covers the whole launch.')
row('6–9 minutes','<b>Challenge the explanation.</b> Ask whether the new orders came from shoppers who received faster replies. No linked evidence appears on the sheet. Keep the improvement and investigate another obstacle.')
row('9–12 minutes','<b>Choose an intervention.</b> Keep afternoon coverage. Ask Cara where a shopper can fail to complete payment. Assign Ana to investigate with Cara. Move technical troubleshooting outside the meeting.')
row('12–15 minutes','<b>Read back the commitment.</b> Ana will report checkout findings on Day 23. Dan will track the remaining orders daily. Ask what each person will bring to the next check and write down any unresolved question.')
h('A promise the team can check')
p('“By Day 23, I will bring the failed payment count, the causes Cara and I can verify, and a recommendation.” That is an example of the evidence Ana could agree to bring. The scenario supplies no finding yet.')
note('The meeting ends when each owner can describe the evidence they will present next time.')
# 16
page('Forecast   /   The second report','The compass moves. Is it enough?','On Day 21 the team meets the reply target. Orders rise to 49. The next question is how fast the remaining 51 orders would have to arrive.')
table([168,126,D-294],[['Question','Calculation','Interpretation'],['Change in reply rate','90% − 60%','Up 30 percentage points'],['Orders added in week','49 − 24 = 25','25 new paid orders'],['Recent daily pace','25 ÷ 7 = 3.57','About 3.6 orders per day'],['Required daily pace','51 ÷ 9 = 5.67','About 5.7 orders per day'],['Day 30 projection','49 + 9 × (25 ÷ 7)','About 81 orders if pace holds']])
txt(L,y+10,'PAID ORDERS    /    CUMULATIVE','B',9,grey)
x1=L+15;x2=L+183;x3=L+389;t=y+95
rule(x1,t,x2,t-25,teal,2.5)
c.setDash(5,3);rule(x2,t-25,x3,t-57,teal,1.7);c.setDash()
for a,b,v in [(x1,t,'24'),(x2,t-25,'49'),(x3,t-57,'≈81 at pace'),(x3,t-76,'100 goal')]:
 c.setFillColor(HexColor(rust if v=='100 goal' else teal));c.circle(a,H-b,3.4,fill=1,stroke=0)
 txt(a+9,b+3,v,'B',10.5,rust if v=='100 goal' else teal)
for a,label in [(x1,'Day 14'),(x2,'Day 21'),(x3,'Day 30')]:txt(a,t+20,label,'B',9.5,grey,'mid')
rule(L,t+26,W-L,t+26);y+=130
h('How Ana would present this to the board')
p('“Our goal remains 100 paid orders by Day 30. We have 49, with nine days left. We met our same-day reply target. At last week’s sales pace, we would finish about 19 orders short. I’m keeping afternoon coverage and checking failed payments with Cara. I’ll report on Day 23.”')
h('What the estimate can support')
p('The projection uses unrounded values and assumes the last seven days represent the next nine. Weekly traffic, promotions, stock availability and checkout reliability can change. A week of data cannot support a confident probability of success.')
p('The Day 21 sheet prints the two pace figures. The estimate of 81 is our calculation. Write “≈81 at the last seven days’ pace” beside Forecast if the board will rely on it. Keep the target at 100.')
note('The next review moves to Day 23 because waiting until Day 28 would leave only two days to act.')
# 17
page('Organizational use   /   Alignment','How one team reports into another','A row deserves a supporting OPPM when its owner must coordinate several people or resolve a material risk. A routine action may need only a name and a due date.')
h('A worked example of a reporting relationship')
p('The following team assignments illustrate how to introduce the method in a larger organization. They extend the store example for teaching purposes.')
table([108,201,D-309],[['Level','What that leader owns','What moves upward'],['Sponsor','A viable launch within the spending limit','A decision about scope, timing or resources'],['Store lead','100 paid orders by Day 30','One reconciled order total, current pace and material risks'],['Sales team','45 timely replies per 50 qualified inquiries','Counts, observation period and staffing exceptions'],['Store operations','Investigate checkout failures by Day 23','Verified failure counts, likely causes and the proposed response']])
h('Agree on the relationship before the first review')
p('Ana gives Ben the intended result and the constraint. Ben chooses an action within his control. His team can maintain a separate sheet if it needs one. At the next review Ana brings a single summary of his findings to the board.')
p('Use one source of truth for each total. If the same shopper talks to sales and then completes checkout, Dan counts the order once. For a combined reply rate, add timely replies and divide by all eligible inquiries. Averaging team percentages can mislead when volumes differ.')
note('The board receives the enterprise sheet. A supporting sheet is available when a director asks for evidence behind a material exception.')
# 18
page('Field practice   /   Paper and pencil','Run the system on paper','Print one A3 landscape copy for the wall. Keep a pencil, an eraser and a dated folder nearby. A team can start without an account, a projector or a new application.')
row('Before work','Write the WIG and reporting date. Enter the supporting objectives down the left. Put one task on each row and outline its planned periods. Draw an open circle for each objective the task serves.')
row('Before the week','Write the owners’ names under the role columns. Mark who does the work and who answers for it. Agree on the scoreboard units, information sources, target dates and risk thresholds.')
row('During work','Fill a scheduled square only after completing that period’s work. When the last planned square on a row is filled, fill its assigned circles. For a recurring task, leave future periods open.')
row('At the cutoff','Write actual values beside targets. Add the dated checkpoint and the gap in the summary. Mark an unresolved issue with a word or symbol that remains legible on a photocopy. Keep task and risk circle legends separate.')
row('At the meeting','Use the seven stops. Add the next promise, owner and date in pencil, then read the entry aloud. If management changes the baseline, write down who agreed and when.')
row('Afterward','Photocopy or scan the dated sheet. File that version before erasing or updating the wall copy. Give absent participants the same report and keep supporting evidence available.')
note('The wall copy is live because someone is responsible for keeping it current. A print date alone cannot guarantee that the numbers are fresh.')
# 19
page('Quality control   /   Presenter rehearsal','Can the page survive a challenge?','Ask a colleague to play the director. Give them the sheet without an introduction. Where they hesitate, improve the page or prepare the missing evidence.')
row('“Which 40?”','Point to the Day 14 sales checkpoint. Distinguish it from 45 timely replies, 50 qualified inquiries and 100 final orders. Every number needs a unit and period.')
row('“Why green?”','Name the completed work behind the green marks. Show the target for orders separately. A green task row and an off-target outcome can coexist.')
row('“Did Ben cause the increase?”','Explain the improvement in reply times and the concurrent rise in orders. Identify other explanations and the evidence needed to test them. Leave the causal question open.')
row('“Who owns checkout?”','Use the current report. Cara was responsible for reviewing failed payments on Day 14. On Day 21 Ana is accountable and responsible for the investigation, with Cara consulted. A dated record preserves this change.')
row('“What do you want from us?”','Distinguish information for the board, a recommendation for consideration and an explicit request for approval. If no decision is needed, state the next review date and who will return.')
h('When one sheet needs supporting evidence')
p('Keep the sheet as the main report. Supply a reconciliation, contract or technical analysis separately when the decision calls for it. If the underlying evidence is disputed, say so and agree who will verify it. Shrinking the type to fit more detail defeats the purpose.')
note('Every material assertion should be traceable to a cell, a stated calculation or a clearly identified proposal. Every material entry should be explainable.')
# 20
page('Conclusion   /   References','The test is the next decision','A well-designed OPPM makes it possible to begin with one goal, see the score and end with an action someone will defend at the next review.')
p('At the first meeting, Ana changes the afternoon shift. At the second, she keeps that shift and shortens the time to the checkout review. The same sheet supports both decisions because it retains the goal while the evidence changes.')
h('Try it at your next review')
p('Bring the page your team already uses. Write the WIG, actual result and dated target where everyone can see them. Pick one action measure and one owner. Run the seven-stop report. Ask the listener to repeat the next decision, the responsible person and the date.')
h('Sources and scope')
for tag,body in [
('[1]',link('https://oppmi.com/about-project-management.cfm','One-Page Project Manager, “About One-Page Project Manager.”')+' Clark and Mick Campbell’s approach to summarizing and communicating projects.'),
('[2]',link('https://www.franklincovey.com/courses/the-4-disciplines/','FranklinCovey, The 4 Disciplines of Execution®.')+' Source for the four disciplines and their canonical order.'),
('[3]',link('https://pages.franklincovey.com/rs/524-AUO-315/images/MRK1948901_FY204DX_FC-ExclBookSum_DigCamVer_%5Bv1.0.2%5D.pdf#page=15','FranklinCovey, The 4 Disciplines of Execution, executive book summary.')+' Discussion of influence and prediction in selecting lead measures.'),
('[4]',link(home+'the-first-100-orders','3neti R&amp;D OPC, The First 100 Orders.')+' Simulated plans and source figures. Download the original sheets for '+', '.join(link(home+'examples/orders'+suffix+'.pdf','Day '+d) for d,suffix in [('1',''),('14','-14'),('21','-21')])+'.')]:
 row(tag,body,35,10.9)
y+=10
y+=para(L,y,'The compass analogy, the seven-stop presentation order, the scripts, timing and paper conventions are proposals by 3neti R&amp;D OPC. OPPM Studio is an independent product. This publication implies no affiliation, endorsement or certification by the framework owners.',D,10.3,14,'R',grey)+17
txt(L,y+16,'One page. One goal. Everyone accountable.','G',16,teal)
print(n,round(y));c.save()
base=PdfReader('base.pdf');assert len(base.pages)==20
a=PdfReader('Day-14-Annotated-A3.pdf').pages[0]
k=D/float(a.mediabox.width)
base.pages[8].merge_transformed_page(a, Transformation().scale(k).translate(L,H-map_y-k*float(a.mediabox.height)))
for name,seq,title in [('The-One-Page-Execution-Map',range(20),'The One-Page Execution Map'),('Presenters-Guide',range(9,16),'Presenter’s Guide | The First 100 Orders')]:
 writer=PdfWriter()
 for j,i in enumerate(seq):
  writer.add_page(base.pages[i]);writer.add_outline_item(names[i],j)
 writepdf(writer,name,title)

spread=PdfWriter()
for i in (11,12,13):
 panel=spread.add_blank_page(1800,842)
 panel.merge_page(a)
 panel.merge_transformed_page(base.pages[i],Transformation().translate(1204,0))
writepdf(spread,'Day-14-Board-Review','Day 14 | Board rehearsal')
