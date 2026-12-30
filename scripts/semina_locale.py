"""Dati finti per l'istanza di compose.locale.yml: un superadmin, due clienti, un form ciascuno.

Solo su un'istanza appena creata, sul proprio computer. Lanciare dalla radice del repo.
"""
import json, subprocess, urllib.error, urllib.request
B='http://localhost:8880/api'
def chiama(m, u, corpo=None, tok=None):
    h={'Accept':'application/json','Content-Type':'application/json'}
    if tok: h['Authorization']='Bearer '+tok
    r=urllib.request.Request(B+u, data=json.dumps(corpo).encode() if corpo is not None else None, headers=h, method=m)
    try:
        with urllib.request.urlopen(r) as x: return x.status, json.loads(x.read() or b'null')
    except urllib.error.HTTPError as e: return e.code, e.read().decode()[:300]
P='Prova-locale-123!'
def registra(nome, email, **altro):
    s=chiama('POST','/register',dict(name=nome,email=email,password=P,password_confirmation=P,agree_terms=True,hear_about_us='x',**altro))
    print('register',email,s[0], '' if s[0]<300 else s[1])
    return chiama('POST','/login',dict(email=email,password=P))[1]['token']
su=registra('Gestore','super@planbform.test')
ws={}
for l in 'AB':
    s=chiama('POST','/open/workspaces/create',{'name':f'Studio {l}','emoji':''},su); print('ws',s[0], '' if s[0]<300 else s[1])
lista=chiama('GET','/open/workspaces',tok=su)[1]
for w in lista: ws[w['name']]=w['id']
print(ws)
for l in 'AB':
    s=chiama('POST',f"/open/workspaces/{ws['Studio '+l]}/users/add",{'email':f'cliente.{l.lower()}@planbform.test','role':'admin'},su); print('invite',s[0],s[1])
    token=subprocess.run("docker compose -f compose.locale.yml exec -T db psql -U prova -d prova -tAc \"select token from user_invites where email='cliente.%s@planbform.test'\""%l.lower(),shell=True,capture_output=True,text=True).stdout.strip()
    ct=registra(f'Cliente {l}',f'cliente.{l.lower()}@planbform.test',invite_token=token)
    corpo={'workspace_id':ws['Studio '+l],'title':f'Contatti {l}','visibility':'public','theme':'default','width':'centered','size':'md','border_radius':'small','color':'#3B82F6','dark_mode':'light','language':'en','font_family':None,'presentation_style':'classic','uppercase_labels':False,'no_branding':False,'transparent_background':False,'submit_button_text':'Invia','re_fill_button_text':'Ancora','submitted_text':'<p>Grazie</p>','use_captcha':False,'capture_ip_address':False,'layout_rtl':False,'can_be_indexed':False,'auto_save':True,'database_fields_update':None,'properties':[{'id':'nome','name':'Nome','type':'text','hidden':False,'required':False}]}
    s=chiama('POST','/open/forms',corpo,ct); print('form',s[0], '' if s[0]<300 else s[1])
    if l=='A':
        fid=s[1]['form']['id']
        s=chiama('POST',f'/open/forms/{fid}/integrations',{'integration_id':'slack','status':'active','data':{'slack_webhook_url':'https://hooks.slack.com/services/finto/finto/finto'}},su); print('slack',s[0], '' if s[0]<300 else s[1])
