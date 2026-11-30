import {Composition} from 'remotion';
import {Briefing} from './Briefing';

export const RemotionRoot: React.FC = () => {
  return (
    <Composition
      id="Briefing"
      component={Briefing}
      durationInFrames={780}
      fps={30}
      width={1920}
      height={1080}
    />
  );
};
