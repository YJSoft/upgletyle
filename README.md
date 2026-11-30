Upgletyle Blogging Tool
=========

업글타일은 XE CMS에서 동작하는 블로그 모듈입니다
누구나 이 모듈을 XE와 함께 설치하여 설치형블로그를 운영하실 수 있습니다.

업글타일은 XE-TEXTYLE 모듈(https://github.com/xpressengine/xe-module-textyle)을 FORK한 모듈이며 당시 기존 XE 개발팀에서 SVN으로 운영하여 GITHUB의 FORK 서비스를 사용할수 없어 자체적으로 깃허브를 생성하여 시작된 프로젝트입니다.

업글타일 소스코드에 대한 모든 저작권은 [XE-TEXTYLE LICENSE](https://github.com/xpressengine/xe-module-textyle/blob/master/LICENSE) 를 따름을 알려드립니다.

### 설치위치
/XE설치위치/modules/upgletyle/


### XE 비공식 패치판 0.1.7

이 저장소의 `xe` 브랜치는 UPGLE의 업글타일 0.1.4에서 분기했습니다. YJSoft가 PHP 5.3~8.4 호환성과 XE의 사이트 번호 기반 분양·관리 동작을 정비했습니다. [원본 업글타일](https://github.com/upgle/upgletyle/tree/5ab0d91d9a0f77c968efd3b8e12303232fce1831)

새 블로그는 사이트의 기본 편집기로 글을 작성합니다. 기존 블로그는 설치된 편집기를 계속 사용하며, 선택했던 스킨이 없어지면 사이트 기본 편집기로 열립니다. 단락편집기(`dreditor`)와 글감 모듈(`material`)은 선택 사항입니다. 글감 모듈이 있는 사이트에서만 관리 화면에 글감보관함이 표시됩니다.

가상사이트 관리가 반영된 XE 코어 master의 쉬운설치에서 업글타일을 설치하거나 업데이트할 수 있습니다. 설치 경로는 `modules/upgletyle`입니다. 대시보드에 모듈 설치 또는 업데이트가 표시되면 실행하세요. 로컬 블로그, VID형 블로그, 도메인형 블로그를 지원합니다. 기존 블로그의 글과 사이트 번호는 그대로 사용합니다. [XE 코어](https://github.com/YJSoft/xe-core/tree/master)

블로그 관리 바로가기는 `index.php?up_act=up-admin`, 새 글 쓰기는 `index.php?up_act=up-post`, 전체 블로그 관리는 `index.php?up_act=up-setup`입니다. 한 사이트에 블로그가 여럿이면 `&mid=블로그MID`를, VID 방식 가상사이트라면 `&vid=사이트ID`를 붙이세요. 예전 날짜형 고유주소를 선택한 블로그도 문서번호 주소를 사용합니다. 서버에 이전 날짜 규칙이 남아 있고 주소에서 블로그를 식별할 수 있으면 기존 날짜 링크도 새 주소로 연결됩니다.

블로그에 게시판이나 별도 페이지를 추가하는 추가 메뉴는 VID 또는 도메인으로 분양한 블로그에서 관리합니다. 기본 사이트 안의 로컬 블로그에서 이 기능이 필요하면 업글타일 관리 화면에서 먼저 VID나 도메인을 지정하세요.

공개 화면은 모듈에 설치된 스킨을 사용합니다. 이전 버전에서 웹 편집한 스킨은 파일을 백업한 뒤 운영자가 내용을 확인하고 `modules/upgletyle/custom_skins/<모듈 번호>/`에 설치하면 같은 블로그에 적용됩니다. 기존 첨부 파일의 URL은 유지됩니다. 최고관리자의 웹 템플릿 편집은 이 블로그 전용 디렉터리에 쓰기 권한이 있을 때 사용할 수 있습니다.

원본의 GPLv2 본문은 LICENSE에, 기반이 된 XE-Textyle의 저작권 및 LGPL 고지는 LICENSE-Textyle에 보존했습니다. [XE-Textyle 원본](https://github.com/xpressengine/xe-module-textyle/tree/8f7c54889c9a242cf8110f4cd0927950dfa89c0e)
