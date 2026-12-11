import urllib.request,urllib.error,http.cookiejar,json,re,os
base='http://127.0.0.1:8097'
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
def req(c,path,data=None,token=None):
 headers={}
 if token:headers={'Content-Type':'application/json','X-CSRF-Token':token}
 body=None if data is None else (json.dumps(data).encode() if token else urllib.parse.urlencode(data).encode())
 try:r=c.open(urllib.request.Request(base+path,data=body,headers=headers),timeout=20)
 except urllib.error.HTTPError as e:r=e
 return r.code,r.headers,r.read().decode()
c=client();code,h,b=req(c,'/');assert code==303 and h['Location']=='/login'
for path in ['/api/labs','/api/deceased','/api/users']:
 assert req(c,path)[0]==401,path
code,h,b=req(c,'/login');assert code==200 and 'private-clinical-data' not in b and 'hdAuditSnapshot' not in b
for credential in json.loads(os.environ['HD_AUTH_TEST_CREDENTIALS'])['credentials']:
 c=client();_,_,html=req(c,'/login');csrf=re.search(r'name="csrf" value="([^"]+)"',html)[1]
 code,h,_=req(c,'/login',{'csrf':csrf,'username':credential['username'],'password':credential['temporary_password']});assert code==303 and h['Location']=='/change-password'
 code,_,body=req(c,'/api/auth/me');identity=json.loads(body);assert code==200 and identity['user']['role']==credential['role'] and 'password_hash' not in body
 assert req(c,'/api/labs')[0]==428
 code,_,body=req(c,'/change-password');assert code==200 and 'private-clinical-data' not in body
 code,h,_=req(c,'/logout',{'csrf':identity['csrf']});assert code==303
 assert req(c,'/api/auth/me')[0]==401
print('Passed: live anonymous gates, no patient bootstrap on login, both initial logins, forced password change and logout. Initial passwords unchanged.')
